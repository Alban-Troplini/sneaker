<?php

namespace App\Services;

use App\Enums\LocationType;
use App\Enums\MovementReason;
use App\Enums\PaymentMethod;
use App\Exceptions\RegisterUnavailable;
use App\Exceptions\TillRefused;
use App\Models\Cart;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\User;
use App\Models\Variant;
use App\Support\InvoiceCustomer;
use App\Support\Money;
use App\Support\SaleItems;
use App\Support\SalePayment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Unico punto che scrive vendite, righe e i loro pagamenti. I rimborsi li scrive
 * ReturnService, che per un cambio registra qui la nuova vendita.
 *
 * L'ordine dei blocchi è sempre lo stesso: cassa, apertura, carrello (o, per un
 * reso, la vendita di partenza), varianti in ordine di id, prodotti, storico dei
 * prezzi, promozioni e, per ultima, la numerazione delle fatture. Così due casse
 * che vendono gli stessi articoli si aspettano, senza bloccarsi a vicenda, e chi
 * cambia prezzi o promozioni aspetta le vendite in corso.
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
                throw new RegisterUnavailable(__(':register è disattivata: scegli un\'altra cassa.', ['register' => $register->name]));
            }

            $session = $this->sessions->current($register, lock: true)
                ?? throw new TillRefused(__(':register è chiusa: per incassare va aperta. Il carrello è rimasto com\'era.', ['register' => $register->name]));
            $cart = $this->carts->activeCart($register)
                ?? throw new TillRefused(__('Il carrello è vuoto: non c\'è niente da incassare.'), changed: true);

            $quantities = $cart->lines()->orderBy('variant_id')->pluck('qty', 'variant_id')->all();
            $this->stock->lock(array_keys($quantities));
            $items = $this->price($quantities);
            $this->check($payment, $cart, $items->totalCents);

            $sale = $this->record($session, $items, [
                [PaymentMethod::Cash, $payment->cashCents, false],
                [PaymentMethod::Card, $payment->cardCents, false],
            ], $payment->cashReceivedCents, $payment->clientUuid, $user);

            $this->carts->discard($cart);

            if ($customer !== null) {
                // Per ultima: la riga della numerazione resta bloccata il meno possibile.
                $this->invoices->issue($sale, $customer, $user);
            }

            return $sale;
        }, self::ATTEMPTS);
    }

    /**
     * Gli articoli con i prezzi di adesso, promozioni comprese. Va chiamato dopo
     * `StockService::lock`, con almeno le stesse varianti. L'ora si legge una
     * volta sola, dopo i blocchi: la vendita avrà proprio quella, così una
     * promozione che comincia o finisce nel frattempo sta tutta prima o tutta dopo.
     *
     * @param  array<int, int>  $quantities  pezzi per id della variante
     */
    public function price(array $quantities): SaleItems
    {
        $variants = $this->variants(array_keys($quantities));
        $now = now()->toImmutable();
        $prices = $this->pricing->quotesForSale($variants, $now);
        $total = array_sum(array_map(fn (int $id, int $qty) => $prices[$id]->cents * $qty, array_keys($quantities), $quantities));

        return new SaleItems($quantities, $variants, $prices, $total, $now);
    }

    /**
     * Salva vendita, righe, movimenti e pagamenti dentro la transazione di chi
     * chiama, che ha già controllato gli importi.
     *
     * @param  list<array{PaymentMethod, int, bool}>  $payments  metodo, centesimi e se è la parte coperta da un reso
     */
    public function record(RegisterSession $session, SaleItems $items, array $payments, ?int $cashReceivedCents, string $clientUuid, User $user): Sale
    {
        if (array_sum(array_column($payments, 1)) !== $items->totalCents) {
            throw new LogicException('I pagamenti non sommano al totale della vendita.');
        }

        $shop = Location::ofType(LocationType::Shop);
        $available = $this->stock->levels(array_keys($items->quantities), $shop);
        $hasCash = array_filter($payments, fn (array $payment) => $payment[0] === PaymentMethod::Cash && $payment[1] > 0 && ! $payment[2]) !== [];

        $sale = (new Sale)->forceFill([
            'client_uuid' => $clientUuid,
            'register_session_id' => $session->id,
            'user_id' => $user->id,
            'total_cents' => $items->totalCents,
            'cash_received_cents' => $hasCash ? $cashReceivedCents : null,
            'sold_at' => $items->at,
        ]);
        $sale->save();

        foreach ($items->quantities as $id => $qty) {
            $variant = $items->variants[$id];

            (new SaleLine)->forceFill([
                'sale_id' => $sale->id,
                'variant_id' => $id,
                'qty' => $qty,
                'list_price_cents' => $items->prices[$id]->listCents,
                'unit_price_cents' => $items->prices[$id]->cents,
                'vat_rate' => $variant->product->vat_rate,
                'unit_cost' => $variant->avg_cost,
                'promotion_id' => $items->prices[$id]->promotionId,
                'stock_anomaly' => $qty > $available[$id],
                'inactive' => ! $variant->active || ! $variant->product->active,
            ])->save();

            $this->stock->move($id, $shop, -$qty, MovementReason::Sale, $sale, $user);
        }

        foreach ($payments as [$method, $cents, $exchanged]) {
            if ($cents > 0) {
                (new Payment)->forceFill([
                    'sale_id' => $sale->id,
                    'register_session_id' => $session->id,
                    'method' => $method,
                    'amount_cents' => $cents,
                    'exchanged' => $exchanged,
                ])->save();
            }
        }

        return $sale;
    }

    /**
     * Prima il totale: se è cambiato, gli importi scritti sono giusti per
     * quello vecchio e vanno solo riletti.
     */
    private function check(SalePayment $payment, Cart $cart, int $total): void
    {
        if ($cart->id !== $payment->cartId || $total !== $payment->totalCents) {
            throw new TillRefused(__('Il totale è cambiato: ora è :total. Controlla e conferma.', ['total' => Money::format($total)]), changed: true);
        }

        if ($payment->cashCents + $payment->cardCents !== $total) {
            throw new TillRefused(__('I pagamenti non sommano al totale di :total.', ['total' => Money::format($total)]));
        }

        if ($payment->cashCents > 0 && ($payment->cashReceivedCents ?? 0) < $payment->cashCents) {
            throw new TillRefused(__('I contanti ricevuti non bastano: ne servono :amount.', ['amount' => Money::format($payment->cashCents)]));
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
