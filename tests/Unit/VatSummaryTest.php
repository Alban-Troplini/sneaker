<?php

namespace Tests\Unit;

use App\Support\VatSummary;
use PHPUnit\Framework\TestCase;

class VatSummaryTest extends TestCase
{
    public function test_vat_is_taken_out_of_the_total_of_each_rate()
    {
        $this->assertSame([
            ['rate' => 22, 'taxable_cents' => 11459, 'vat_cents' => 2521, 'total_cents' => 13980],
            ['rate' => 4, 'taxable_cents' => 1433, 'vat_cents' => 57, 'total_cents' => 1490],
        ], VatSummary::of([
            ['vat_rate' => 4, 'total_cents' => 1490],
            ['vat_rate' => 22, 'total_cents' => 8990],
            ['vat_rate' => 22, 'total_cents' => 4990],
        ]));
    }

    public function test_taxable_plus_vat_is_always_what_was_paid()
    {
        foreach ([22, 10, 5, 4, 0] as $rate) {
            foreach ([...range(0, 3000), 9_999_999, 123_456_789] as $cents) {
                [$row] = VatSummary::of([['vat_rate' => $rate, 'total_cents' => $cents]]);

                $this->assertSame($cents, $row['taxable_cents'] + $row['vat_cents']);
                // L'errore è al massimo mezzo centesimo: 2 × |IVA × (100 + r) − totale × r| ≤ 100 + r.
                $this->assertLessThanOrEqual(100 + $rate, 2 * abs($row['vat_cents'] * (100 + $rate) - $cents * $rate));
                // Il controllo dell'XML ammette un centesimo tra IVA e imponibile per aliquota.
                $this->assertLessThanOrEqual(100, abs($row['taxable_cents'] * $rate - $row['vat_cents'] * 100));
            }
        }
    }
}
