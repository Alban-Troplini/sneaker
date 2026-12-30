<?php

namespace App\Services;

use App\Enums\MovementReason;
use App\Enums\PaymentMethod;
use App\Enums\ReturnCondition;
use App\Enums\ReturnOutcome;
use App\Enums\ReturnReason;
use App\Exceptions\RegisterUnavailable;
use App\Exceptions\TillRefused;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\ReturnLine;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleReturn;
use App\Models\User;
use App\Support\Money;
use App\Support\ReturnDraft;
use App\Support\ReturnTerms;
use App\Support\SaleBalance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Unico punto che scrive resi, righe di reso e rimborsi.
 *
 * L'ordine dei blocchi è quello di SaleService, con la vendita di partenza al
 * posto del carrello: cassa, apertura, vendita, varianti in ordine di id,
 * prodotti, storico dei prezzi, promozioni e, per ultima, la numerazione. Con la vendita bloccata due resi
 * insieme si mettono in fila, e così un reso e la fattura della stessa vendita.
 */
class ReturnService
{
    /** Se due operazioni si bloccano a vicenda, MySQL ne annulla una: si riprova. */
    private const ATTEMPTS = 3;

    public function __construct(
        private RegisterSessionService $sessions,
        private StockService $stock,
        private CostService $costs,
        private SaleService $sales,
        private InvoiceService $invoices,
        private ReturnTerms $terms,
    ) {}

    /**
     * Registra il reso, con il rimborso o con la nuova vendita di un cambio, e la
     * nota di credito se c'era la fattura: tutto insieme o niente. Una richiesta
     * già registrata dà lo stesso reso, con `wasRecentlyCreated` falso. I
     * documenti si stampano dopo, con PrintService.
     */
    public function register(Register $register, Sale $sale, ReturnDraft $draft, User $user): SaleReturn
    {
        return DB::transaction(function () use ($register, $sale, $draft, $user): SaleReturn {
            // Prima i blocchi, poi le altre letture: così vedono già il lavoro di chi era in fila.
            $register = Register::query()->lockForUpdate()->findOrFail($register->id);
            $session = $this->sessions->current($register, lock: true);
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $done = SaleReturn::query()->where('client_uuid', $draft->clientUuid)->first();

            if ($done !== null) {
                return $done;
            }

            if (! $register->active) {
                throw new RegisterUnavailable(__(':register è disattivata: scegli un\'altra cassa.', ['register' => $register->name]));
            }

            if ($session === null) {
                throw new TillRefused(__(':register è chiusa: per registrare un reso va aperta.', ['register' => $register->name]));
            }

            $balance = SaleBalance::of($sale);
            $saleLines = $sale->lines->keyBy('id');
            $total = $this->check($sale, $draft, $balance);

            // Il costo medio usa i pezzi di prima del reso, in tutte le sedi.
            $returnedIds = array_map(fn (array $line) => $saleLines[$line['sale_line_id']]->variant_id, $draft->lines);
            $stock = $this->stock->lock([...$returnedIds, ...array_keys($draft->items)]);

            $return = (new SaleReturn)->forceFill([
                'client_uuid' => $draft->clientUuid,
                'sale_id' => $sale->id,
                'register_session_id' => $session->id,
                'user_id' => $user->id,
                'seller_id' => $sale->user_id,
                'outcome' => $draft->items === [] ? ReturnOutcome::Refund : ReturnOutcome::Exchange,
                'total_cents' => $total,
                'returned_at' => now(),
            ]);
            $return->save();

            // I pezzi rientrano prima di quelli nuovi: in un cambio può uscire proprio lo stesso articolo.
            foreach ($draft->lines as $line) {
                $this->takeBack($return, $saleLines[$line['sale_line_id']], $line, $stock, $user);
            }

            $this->settle($return, $session, $draft, $balance, $user);

            if ($sale->invoice !== null) {
                // Per ultima: la riga della numerazione resta bloccata il meno possibile.
                $this->invoices->credit($return, $sale->invoice, $user);
            }

            return $return;
        }, self::ATTEMPTS);
    }

    /**
     * Pezzi, termini e valore del reso, sempre al prezzo pagato.
     */
    private function check(Sale $sale, ReturnDraft $draft, SaleBalance $balance): int
    {
        $wanted = [];
        $total = 0;

        foreach ($draft->lines as ['sale_line_id' => $id, 'qty' => $qty, 'reason' => $reason]) {
            $line = $sale->lines->firstWhere('id', $id)
                ?? throw new TillRefused(__('Un articolo non fa parte della vendita :code.', ['code' => $sale->code]));

            if (! $this->terms->accepts($sale, $reason)) {
                $day = $this->terms->lastDay($sale, $reason)->format('d/m/Y');

                throw new TillRefused($reason === ReturnReason::Defect
                    ? __('La garanzia di 2 anni sui difetti è finita il :day.', ['day' => $day])
                    : __('Il termine per rendere è finito il :day. Dopo si accetta solo un difetto.', ['day' => $day]));
            }

            $wanted[$id] = ($wanted[$id] ?? 0) + $qty;
            $total += $qty * $line->unit_price_cents;
        }

        foreach ($wanted as $id => $qty) {
            if ($qty > $balance->remaining($id)) {
                $left = $balance->remaining($id);

                throw new TillRefused($left === 0
                    ? __('Un articolo è già stato reso tutto. Ricontrolla i pezzi.')
                    : __('Di un articolo resta da rendere :left, non :qty. Ricontrolla i pezzi.', ['left' => $left, 'qty' => $qty]), changed: true);
            }
        }

        if ($total !== $draft->totalCents) {
            throw new TillRefused(__('Il valore del reso è :total. Controlla e conferma.', ['total' => Money::format($total)]), changed: true);
        }

        return $total;
    }

    /**
     * @param  array{qty: int, reason: ReturnReason, condition: ReturnCondition}  $line
     * @param  array<int, int>  $stock  pezzi in tutte le sedi per id della variante, aggiornati a ogni riga
     */
    private function takeBack(SaleReturn $return, SaleLine $sold, array $line, array &$stock, User $user): void
    {
        ['qty' => $qty, 'reason' => $reason, 'condition' => $condition] = $line;

        (new ReturnLine)->forceFill([
            'return_id' => $return->id,
            'sale_line_id' => $sold->id,
            'qty' => $qty,
            'reason' => $reason,
            'condition' => $condition,
            'unit_price_cents' => $sold->unit_price_cents,
            'vat_rate' => $sold->vat_rate,
            'unit_cost' => $sold->unit_cost,
        ])->save();

        $this->costs->takeBack($sold->variant_id, $stock[$sold->variant_id], $qty, $sold->unit_cost);
        $this->stock->move($sold->variant_id, Location::ofType($condition->location()), $qty, MovementReason::Return, $return, $user);
        $stock[$sold->variant_id] += $qty;
    }

    /**
     * La nuova vendita, se c'è, e i pagamenti.
     *
     * In un cambio la parte del reso che paga la nuova vendita si registra con due
     * righe opposte, con lo stesso metodo e segnate `exchanged`: una negativa sul
     * reso e una positiva sulla vendita. Il denaro vero è solo la differenza. Così
     * i pagamenti di ogni documento sommano al suo totale, gli attesi della cassa
     * cambiano solo della differenza e la nuova vendita ricorda con quale metodo
     * era stata pagata quella di prima.
     */
    private function settle(SaleReturn $return, RegisterSession $session, ReturnDraft $draft, SaleBalance $balance, User $user): void
    {
        $items = $draft->items === [] ? null : $this->sales->price($draft->items);

        foreach ($items->variants ?? [] as $variant) {
            if (! $variant->active || ! $variant->product->active) {
                throw new TillRefused(__(':name :color è stato disattivato: non si può vendere. Toglilo dai nuovi articoli.', ['name' => $variant->product->name, 'color' => $variant->color]));
            }
        }

        if ($items !== null && $items->totalCents !== $draft->itemsTotalCents) {
            throw new TillRefused(__('I prezzi sono cambiati: i nuovi articoli ora costano :total. Controlla e conferma.', ['total' => Money::format($items->totalCents)]), changed: true);
        }

        $new = $items->totalCents ?? 0;
        $difference = $new - $return->total_cents;

        if ($draft->cashCents + $draft->cardCents !== abs($difference)) {
            throw new TillRefused(__('Gli importi non sommano alla differenza di :amount.', ['amount' => Money::format(abs($difference))]));
        }

        if ($difference > 0 && $draft->cashCents > 0 && ($draft->cashReceivedCents ?? 0) < $draft->cashCents) {
            throw new TillRefused(__('I contanti ricevuti non bastano: ne servono :amount.', ['amount' => Money::format($draft->cashCents)]));
        }

        [$cash, $card] = $difference < 0 ? [$draft->cashCents, $draft->cardCents] : [0, 0];

        foreach ([[PaymentMethod::Cash, $cash], [PaymentMethod::Card, $card]] as [$method, $cents]) {
            if ($cents > $balance->refundable($method)) {
                $max = ['amount' => Money::format($balance->refundable($method))];

                throw new TillRefused($method === PaymentMethod::Cash
                    ? __('Il rimborso va fatto come ha pagato il cliente: in contanti si possono rendere al massimo :amount.', $max)
                    : __('Il rimborso va fatto come ha pagato il cliente: su carta si possono rendere al massimo :amount.', $max));
            }

            $this->pay($return, $session, $method, $cents, false);
        }

        if ($items === null) {
            return;
        }

        // Ciò che resta del reso paga la nuova vendita: prima la parte che era stata pagata con carta.
        $covered = min($new, $return->total_cents);
        $coveredCard = min($covered, $balance->refundable(PaymentMethod::Card) - $card);
        $coveredCash = $covered - $coveredCard;

        $this->pay($return, $session, PaymentMethod::Cash, $coveredCash, true);
        $this->pay($return, $session, PaymentMethod::Card, $coveredCard, true);

        $sale = $this->sales->record($session, $items, [
            [PaymentMethod::Cash, $coveredCash, true],
            [PaymentMethod::Card, $coveredCard, true],
            ...($difference > 0 ? [
                [PaymentMethod::Cash, $draft->cashCents, false],
                [PaymentMethod::Card, $draft->cardCents, false],
            ] : []),
        ], $draft->cashReceivedCents, (string) Str::uuid(), $user);

        // Il reso nasce prima perché serve ai movimenti: il collegamento si scrive qui, una volta sola.
        $return->forceFill(['exchange_sale_id' => $sale->id])->saveQuietly();
    }

    private function pay(SaleReturn $return, RegisterSession $session, PaymentMethod $method, int $cents, bool $exchanged): void
    {
        if ($cents === 0) {
            return;
        }

        (new Payment)->forceFill([
            'return_id' => $return->id,
            'register_session_id' => $session->id,
            'method' => $method,
            'amount_cents' => -$cents,
            'exchanged' => $exchanged,
        ])->save();
    }
}
