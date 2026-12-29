<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Sale;
use App\Models\SaleLine;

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
                ->map(fn (Payment $payment) => $payment->only(['method', 'amount_cents']))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Sale $sale, ?PrintJob $receipt): array
    {
        $sale->load([...self::RELATIONS, 'lines.variant.size', 'lines.variant.product.brand']);

        return [
            ...$this->summary($sale),
            'cash_received_cents' => $sale->cash_received_cents,
            'change_cents' => $sale->changeCents(),
            'lines' => $sale->lines->map(fn (SaleLine $line) => [
                'id' => $line->id,
                ...$line->variant->label(),
                'qty' => $line->qty,
                'unit_price_cents' => $line->unit_price_cents,
                'total_cents' => $line->qty * $line->unit_price_cents,
                'stock_anomaly' => $line->stock_anomaly,
                'inactive' => $line->inactive,
            ])->all(),
            'receipt' => $this->receipt($receipt),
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
