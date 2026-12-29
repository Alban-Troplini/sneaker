<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Sale;

/**
 * Cosa resta di una vendita dopo i resi già fatti: pezzi da rendere e, per ogni
 * metodo, quanto si può ancora rimborsare.
 */
readonly class SaleBalance
{
    /**
     * @param  array<int, int>  $returned  pezzi già resi, per id della riga di vendita
     * @param  array<string, int>  $refundable  centesimi per metodo di pagamento
     */
    private function __construct(private Sale $sale, private array $returned, private array $refundable) {}

    /**
     * Legge resi e pagamenti di adesso. Per decidere va chiamato con la vendita bloccata.
     */
    public static function of(Sale $sale): self
    {
        $sale->load(['lines', 'returnLines', 'payments', 'returns.payments']);

        $returned = [];

        foreach ($sale->returnLines as $line) {
            $returned[$line->sale_line_id] = ($returned[$line->sale_line_id] ?? 0) + $line->qty;
        }

        // Anche la parte coperta da un cambio: chi aveva pagato con carta e ha
        // cambiato il pezzo, se poi lo rende riceve i soldi sulla carta.
        $payments = $sale->payments->concat($sale->returns->flatMap->payments);
        $refundable = [];

        foreach (PaymentMethod::cases() as $method) {
            $refundable[$method->value] = (int) $payments
                ->filter(fn (Payment $payment) => $payment->method === $method)
                ->sum('amount_cents');
        }

        return new self($sale, $returned, $refundable);
    }

    public function returned(int $saleLineId): int
    {
        return $this->returned[$saleLineId] ?? 0;
    }

    public function remaining(int $saleLineId): int
    {
        return (int) $this->sale->lines->firstWhere('id', $saleLineId)?->qty - $this->returned($saleLineId);
    }

    public function remainingPieces(): int
    {
        return (int) $this->sale->lines->sum('qty') - array_sum($this->returned);
    }

    public function refundable(PaymentMethod $method): int
    {
        return $this->refundable[$method->value];
    }
}
