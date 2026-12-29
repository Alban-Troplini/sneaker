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
     * Le righe di una nota di credito, tenendo conto delle note già fatte per la
     * stessa fattura. L'IVA di ogni aliquota è quella di tutto il reso fin qui
     * meno quella già accreditata: arrotondando ogni nota da sola, la somma
     * potrebbe superare la fattura di qualche centesimo. Così invece, reso tutto,
     * le note coincidono con la fattura.
     *
     * @param  iterable<array{vat_rate: int, total_cents: int}>  $credited  già accreditato
     * @param  iterable<array{vat_rate: int, total_cents: int}>  $lines  di questa nota
     * @return list<array{rate: int, taxable_cents: int, vat_cents: int, total_cents: int}>
     */
    public static function credit(iterable $credited, iterable $lines): array
    {
        $before = array_column(self::of($credited), 'total_cents', 'rate');

        return array_map(function (array $row) use ($before): array {
            ['rate' => $rate, 'total_cents' => $total] = $row;
            $done = $before[$rate] ?? 0;
            $vat = self::included($done + $total, $rate) - self::included($done, $rate);

            return ['rate' => $rate, 'taxable_cents' => $total - $vat, 'vat_cents' => $vat, 'total_cents' => $total];
        }, self::of($lines));
    }

    /**
     * L'IVA contenuta in un importo, con soli numeri interi.
     */
    private static function included(int $cents, int $rate): int
    {
        return intdiv(2 * $cents * $rate + 100 + $rate, 2 * (100 + $rate));
    }
}
