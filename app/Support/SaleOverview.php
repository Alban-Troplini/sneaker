<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleReturn;

/**
 * Le vendite come le vedono le pagine. Le leggono i venditori: niente costi,
 * margini e fornitori.
 */
class SaleOverview
{
    /** Le relazioni da caricare prima di `summary`. */
    public const RELATIONS = ['user', 'session.register', 'payments'];

    /**
     * @return array<string, mixed>
     */
    public function summary(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'code' => $sale->code,
            'sold_at' => $sale->sold_at->toIso8601String(),
            'user' => $sale->user->name,
            'register' => $sale->session->register->name,
            'total_cents' => $sale->total_cents,
            'payments' => $sale->payments
                ->where('exchanged', false)
                ->map(fn (Payment $payment) => $payment->only(['method', 'amount_cents']))
                ->values()
                ->all(),
            // In un cambio, la parte pagata con i pezzi resi.
            'exchanged_cents' => $sale->exchangedCents(),
        ];
    }

    /**
     * @param  callable(SaleReturn): bool  $canSeeReturn  un reso registrato da un altro si vede, ma non si apre
     * @return array<string, mixed>
     */
    public function detail(Sale $sale, ?PrintJob $receipt, callable $canSeeReturn): array
    {
        $sale->load([...self::RELATIONS, 'lines.variant.size', 'lines.variant.product.brand', 'lines.promotion', 'returns.creditNote', 'exchangedFrom']);
        $balance = SaleBalance::of($sale);

        return [
            ...$this->summary($sale),
            'cash_received_cents' => $sale->cash_received_cents,
            'change_cents' => $sale->changeCents(),
            'lines' => $sale->lines->map(fn (SaleLine $line) => [
                'id' => $line->id,
                ...$line->variant->label(),
                'qty' => $line->qty,
                'returned' => $balance->returned($line->id),
                'list_price_cents' => $line->list_price_cents,
                'unit_price_cents' => $line->unit_price_cents,
                'promotion' => $line->promotion?->name,
                'total_cents' => $line->qty * $line->unit_price_cents,
                'stock_anomaly' => $line->stock_anomaly,
                'inactive' => $line->inactive,
            ])->all(),
            'receipt' => $this->receipt($receipt),
            'returns' => $sale->returns->map(fn (SaleReturn $return) => [
                'id' => $return->id,
                'code' => $return->code,
                'returned_at' => $return->returned_at->toIso8601String(),
                'outcome' => $return->outcome->value,
                'total_cents' => $return->total_cents,
                'credit_note' => $return->creditNote?->label(),
                'can_open' => $canSeeReturn($return),
            ])->all(),
            'exchanged_from' => $sale->exchangedFrom === null ? null : [
                ...$sale->exchangedFrom->only(['id', 'code']),
                'can_open' => $canSeeReturn($sale->exchangedFrom),
            ],
            'remaining_pieces' => $balance->remainingPieces(),
        ];
    }

    /**
     * Ciò che la cassa mostra appena incassato.
     *
     * @return array<string, mixed>
     */
    public function closed(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'code' => $sale->code,
            'total_cents' => $sale->total_cents,
            'has_cash' => $sale->paidCents(PaymentMethod::Cash) > 0,
            'has_card' => $sale->paidCents(PaymentMethod::Card) > 0,
            'change_cents' => $sale->changeCents(),
        ];
    }

    /**
     * Null se la ricevuta non è mai stata mandata in stampa.
     *
     * @return array{status: string, late: bool, error: string|null, printer: string, sent_at: string}|null
     */
    public function receipt(?PrintJob $job): ?array
    {
        return $job === null ? null : [
            'status' => $job->status->value,
            'late' => $job->isLate(),
            'error' => $job->error,
            'printer' => $job->printer->name,
            'sent_at' => $job->sent_at->toIso8601String(),
        ];
    }
}
