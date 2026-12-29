<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Enums\ReturnReason;
use App\Models\EmailLog;
use App\Models\PrintJob;
use App\Models\ReturnLine;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleReturn;
use App\Services\PrintService;

/**
 * I resi come li vedono le pagine. Li leggono i venditori: niente costi, margini
 * e fornitori.
 */
class ReturnOverview
{
    /** Le relazioni da caricare prima di `summary`. */
    public const RELATIONS = ['user', 'sale', 'exchangeSale', 'session.register', 'payments', 'creditNote'];

    public function __construct(private PrintService $prints, private SaleOverview $sales, private ReturnTerms $terms, private ShopSettings $settings) {}

    /**
     * Una vendita da cui rendere. Può essere di un altro venditore: solo ciò che
     * serve al reso, senza chi l'ha fatta e senza i dati del cliente.
     *
     * @return array<string, mixed>
     */
    public function returnable(Sale $sale): array
    {
        $balance = SaleBalance::of($sale);
        $sale->load(['invoice', 'lines.variant.size', 'lines.variant.product.brand', 'lines.promotion']);

        return [
            'id' => $sale->id,
            'code' => $sale->code,
            'sold_at' => $sale->sold_at->toIso8601String(),
            'total_cents' => $sale->total_cents,
            'lines' => $sale->lines->sortBy('id')->values()->map(fn (SaleLine $line) => [
                'id' => $line->id,
                ...$line->variant->label(),
                'qty' => $line->qty,
                'returned' => $balance->returned($line->id),
                'remaining' => $balance->remaining($line->id),
                'list_price_cents' => $line->list_price_cents,
                'unit_price_cents' => $line->unit_price_cents,
                'promotion' => $line->promotion?->name,
            ])->all(),
            'refundable' => [
                'contanti' => $balance->refundable(PaymentMethod::Cash),
                'carta' => $balance->refundable(PaymentMethod::Card),
            ],
            'terms' => [
                'days' => $this->settings->returnDays(),
                'last_day' => $this->terms->lastDay($sale, ReturnReason::Size)->toDateString(),
                'open' => $this->terms->accepts($sale, ReturnReason::Size),
                'warranty_day' => $this->terms->lastDay($sale, ReturnReason::Defect)->toDateString(),
                'warranty_open' => $this->terms->accepts($sale, ReturnReason::Defect),
            ],
            'invoice' => $sale->invoice === null ? null : [
                'label' => $sale->invoice->label(),
                // L'indirizzo non serve qui: si dice solo se c'è.
                'has_email' => $sale->invoice->customer()->email !== null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(SaleReturn $return): array
    {
        return [
            'id' => $return->id,
            'code' => $return->code,
            'returned_at' => $return->returned_at->toIso8601String(),
            'user' => $return->user->name,
            'register' => $return->session->register->name,
            'sale_code' => $return->sale->code,
            'outcome' => $return->outcome->value,
            'total_cents' => $return->total_cents,
            // Positiva se il cliente ha pagato, negativa se ha ricevuto.
            'difference_cents' => $return->differenceCents(),
            'credit_note' => $return->creditNote?->label(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(SaleReturn $return): array
    {
        $return->load([
            ...self::RELATIONS, 'exchangeSale.payments', 'creditNote.emails.user', 'creditNote.related',
            'lines.saleLine.variant.size', 'lines.saleLine.variant.product.brand',
        ]);

        $new = $return->exchangeSale;
        $note = $return->creditNote;
        $receipt = $this->prints->lastReturn($return);
        $newReceipt = $new === null ? null : $this->prints->lastReceipt($new);
        $notePrint = $note === null ? null : $this->prints->lastInvoice($note);
        $this->prints->sync(array_filter([$receipt, $newReceipt, $notePrint], fn (?PrintJob $job) => $job !== null));

        return [
            ...$this->summary($return),
            'sale_id' => $return->sale_id,
            'sold_at' => $return->sale->sold_at->toIso8601String(),
            'lines' => $return->lines->map(fn (ReturnLine $line) => [
                'id' => $line->id,
                ...$line->saleLine->variant->label(),
                'qty' => $line->qty,
                'reason' => $line->reason->value,
                'condition' => $line->condition->value,
                'unit_price_cents' => $line->unit_price_cents,
                'total_cents' => $line->qty * $line->unit_price_cents,
            ])->all(),
            'refunds' => $this->amounts(fn (PaymentMethod $method) => $return->refundedCents($method)),
            'receipt' => $this->sales->receipt($receipt),
            'exchange' => $new === null ? null : [
                'sale_id' => $new->id,
                'code' => $new->code,
                'total_cents' => $new->total_cents,
                'paid' => $this->amounts(fn (PaymentMethod $method) => $new->paidCents($method)),
                'change_cents' => $new->changeCents(),
                'receipt' => $this->sales->receipt($newReceipt),
            ],
            'note' => $note === null ? null : [
                'id' => $note->id,
                'type' => $note->type->value,
                'label' => $note->label(),
                'related_label' => $note->related?->label(),
                // Serve per inviarla; gli altri dati del cliente stanno solo nel documento.
                'email' => $note->customer()->email,
                'print' => $this->sales->receipt($notePrint),
                'emails' => $note->emails->map(fn (EmailLog $email) => InvoiceOverview::email($email))->all(),
            ],
        ];
    }

    /**
     * @param  callable(PaymentMethod): int  $of
     * @return list<array{method: string, amount_cents: int}> solo i metodi usati
     */
    private function amounts(callable $of): array
    {
        $rows = array_map(fn (PaymentMethod $method) => ['method' => $method->value, 'amount_cents' => $of($method)], PaymentMethod::cases());

        return array_values(array_filter($rows, fn (array $row) => $row['amount_cents'] > 0));
    }
}
