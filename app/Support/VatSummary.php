<?php

namespace App\Support;

/**
 * Imponibile, IVA e totale per aliquota, partendo da importi IVA inclusa.
 *
 * L'IVA si calcola una volta sola per aliquota, sulla somma degli importi, e si
 * arrotonda al centesimo (mezzo centesimo per eccesso). L'imponibile è la
 * differenza: così imponibile più IVA è sempre uguale a quanto è stato pagato.
 */
class VatSummary
{
    /**
     * @param  iterable<array{vat_rate: int, total_cents: int}>  $lines
     * @return list<array{rate: int, taxable_cents: int, vat_cents: int, total_cents: int}> dall'aliquota più alta
     */
    public static function of(iterable $lines): array
    {
        $totals = [];

        foreach ($lines as ['vat_rate' => $rate, 'total_cents' => $cents]) {
            $totals[$rate] = ($totals[$rate] ?? 0) + $cents;
        }

        krsort($totals);

        return array_map(function (int $rate, int $total): array {
            $vat = self::included($total, $rate);

            return ['rate' => $rate, 'taxable_cents' => $total - $vat, 'vat_cents' => $vat, 'total_cents' => $total];
        }, array_keys($totals), $totals);
    }

    /**
     * L'IVA contenuta in un importo, con soli numeri interi.
     */
    private static function included(int $cents, int $rate): int
    {
        return intdiv(2 * $cents * $rate + 100 + $rate, 2 * (100 + $rate));
    }
}
