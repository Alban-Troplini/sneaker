<?php

namespace App\Services;

use App\Enums\LocationType;
use App\Enums\MovementReason;
use App\Enums\PaymentMethod;
use App\Exceptions\RegisterUnavailable;
use App\Exceptions\TillRefused;
use App\Models\Cart;
use App\Models\CartLine;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\User;
use App\Models\Variant;
use App\Support\InvoiceCustomer;
use App\Support\Money;
use App\Support\SalePayment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Unico punto che scrive vendite, righe e pagamenti.
 *
 * L'ordine dei blocchi è sempre lo stesso: cassa, apertura, carrello, varianti
 * in ordine di id, prodotti e, per ultima, la numerazione delle fatture. Così
 * due casse che vendono gli stessi articoli si aspettano, senza bloccarsi a
 * vicenda.
 */
class SaleService
{
    /** Se due operazioni si bloccano a vicenda, MySQL ne annulla una: si riprova. */
    private const ATTEMPTS = 3;

    public function __construct(
        private RegisterSessionService $sessions,
        private CartService $carts,
        private StockService $stock,
        private PricingService $pricing,
        private InvoiceService $invoices,
    ) {}

    /**
     * Incassa il carrello della cassa: vendita, righe, pagamenti e movimenti,
     * tutto insieme o niente. Una richiesta già registrata dà la stessa vendita,
     * con `wasRecentlyCreated` falso. Se c'è un cliente si emette anche la
     * fattura: se non riesce, non resta neppure la vendita. Ricevuta e fattura si
     * stampano dopo, con PrintService.
     */
    public function sell(Register $register, SalePayment $payment, User $user, ?InvoiceCustomer $customer = null): Sale
    {
        return DB::transaction(function () use ($register, $payment, $user, $customer): Sale {
            // Il blocco è la prima lettura: chi era in fila vede già il lavoro di chi è passato prima.
            $register = Register::query()->lockForUpdate()->findOrFail($register->id);
            $done = Sale::query()->where('client_uuid', $payment->clientUuid)->first();

            if ($done !== null) {
                return $done;
            }

            if (! $register->active) {
                throw new RegisterUnavailable("{$register->name} è disattivata: scegli un'altra cassa.");
            }

            $session = $this->sessions->current($register, lock: true)
                ?? throw new TillRefused("{$register->name} è chiusa: per incassare va aperta. Il carrello è rimasto com'era.");
            $cart = $this->carts->activeCart($register)
                ?? throw new TillRefused('Il carrello è vuoto: non c\'è niente da incassare.', changed: true);

            $lines = $cart->lines()->orderBy('variant_id')->get();
            $quantities = $lines->pluck('qty', 'variant_id')->all();
            $shop = Location::ofType(LocationType::Shop);
            $this->stock->lock(array_keys($quantities));
            $available = $this->stock->levels(array_keys($quantities), $shop);
            $variants = $this->variants(array_keys($quantities));

            $prices = $variants->map(fn (Variant $variant) => $this->pricing->priceCents($variant));
            $total = (int) $lines->sum(fn (CartLine $line) => $prices[$line->variant_id] * $line->qty);
            $this->check($payment, $cart, $total);

            $sale = (new Sale)->forceFill([
                'client_uuid' => $payment->clientUuid,
                'register_session_id' => $session->id,
                'user_id' => $user->id,
                'total_cents' => $total,
                'cash_received_cents' => $payment->cashCents > 0 ? $payment->cashReceivedCents : null,
                'sold_at' => now(),
            ]);
            $sale->save();

            foreach ($lines as $line) {
                [$id, $qty] = [$line->variant_id, $line->qty];
                $variant = $variants[$id];

                (new SaleLine)->forceFill([
                    'sale_id' => $sale->id,
                    'variant_id' => $id,
                    'qty' => $qty,
                    'list_price_cents' => $prices[$id],
                    'unit_price_cents' => $prices[$id],
                    'vat_rate' => $variant->product->vat_rate,
                    'unit_cost' => $variant->avg_cost,
                    'stock_anomaly' => $qty > $available[$id],
                    'inactive' => ! $variant->active || ! $variant->product->active,
                ])->save();

                $this->stock->move($id, $shop, -$qty, MovementReason::Sale, $sale, $user);
            }

            foreach ([
                [PaymentMethod::Cash, $payment->cashCents],
                [PaymentMethod::Card, $payment->cardCents],
            ] as [$method, $cents]) {
                if ($cents > 0) {
                    (new Payment)->forceFill([
                        'sale_id' => $sale->id,
                        'register_session_id' => $session->id,
                        'method' => $method,
                        'amount_cents' => $cents,
                    ])->save();
                }
            }

            $this->carts->discard($cart);

            if ($customer !== null) {
                // Per ultima: la riga della numerazione resta bloccata il meno possibile.
                $this->invoices->issue($sale, $customer, $user);
            }

            return $sale;
        }, self::ATTEMPTS);
    }

    /**
     * Prima il totale: se è cambiato, gli importi scritti sono giusti per
     * quello vecchio e vanno solo riletti.
     */
    private function check(SalePayment $payment, Cart $cart, int $total): void
    {
        if ($cart->id !== $payment->cartId || $total !== $payment->totalCents) {
            throw new TillRefused('Il totale è cambiato: ora è '.Money::format($total).'. Controlla e conferma.', changed: true);
        }

        if ($payment->cashCents + $payment->cardCents !== $total) {
            throw new TillRefused('I pagamenti non sommano al totale di '.Money::format($total).'.');
        }

        if ($payment->cashCents > 0 && ($payment->cashReceivedCents ?? 0) < $payment->cashCents) {
            throw new TillRefused('I contanti ricevuti non bastano: ne servono '.Money::format($payment->cashCents).'.');
        }
    }

    /**
     * Prezzi, IVA e costi di adesso. Letti con un blocco, altrimenti MySQL
     * darebbe quelli di quando la transazione è cominciata, prima della fila.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Variant> per id
     */
    private function variants(array $ids): Collection
    {
        $variants = Variant::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $products = Product::query()
            ->whereKey($variants->pluck('product_id')->unique()->all())
            ->orderBy('id')
            ->sharedLock()
            ->get()
            ->keyBy('id');

        return $variants->each(fn (Variant $variant) => $variant->setRelation('product', $products[$variant->product_id]));
    }
}
