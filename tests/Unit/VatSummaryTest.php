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

    public function test_partial_credits_never_exceed_the_invoice_and_match_it_at_the_end()
    {
        mt_srand(12);

        for ($round = 0; $round < 500; $round++) {
            // Pezzi con prezzi e aliquote a caso, resi in gruppi a caso.
            $pieces = array_map(fn () => ['vat_rate' => [22, 10, 5, 4][mt_rand(0, 3)], 'total_cents' => mt_rand(1, 20000)], range(1, mt_rand(2, 12)));
            $invoice = array_column(VatSummary::of($pieces), null, 'rate');
            $credited = $sum = [];

            while ($pieces !== []) {
                $lines = array_splice($pieces, 0, mt_rand(1, count($pieces)));

                foreach (VatSummary::credit($credited, $lines) as $row) {
                    $this->assertSame($row['total_cents'], $row['taxable_cents'] + $row['vat_cents']);

                    foreach (['taxable_cents', 'vat_cents', 'total_cents'] as $field) {
                        $this->assertGreaterThanOrEqual(0, $row[$field]);
                        $sum[$row['rate']][$field] = ($sum[$row['rate']][$field] ?? 0) + $row[$field];
                        $this->assertLessThanOrEqual($invoice[$row['rate']][$field], $sum[$row['rate']][$field]);
                    }
                }

                $credited = [...$credited, ...$lines];
            }

            foreach ($invoice as $rate => $row) {
                $this->assertSame([$row['taxable_cents'], $row['vat_cents'], $row['total_cents']], [$sum[$rate]['taxable_cents'], $sum[$rate]['vat_cents'], $sum[$rate]['total_cents']]);
            }
        }
    }

    public function test_rounding_each_credit_alone_would_exceed_the_invoice()
    {
        $piece = ['vat_rate' => 22, 'total_cents' => 1494];
        $alone = VatSummary::of([$piece])[0]['vat_cents'];
        $invoice = VatSummary::of([$piece, $piece, $piece])[0]['vat_cents'];
        $this->assertNotSame($invoice, 3 * $alone);

        $credits = [VatSummary::credit([], [$piece]), VatSummary::credit([$piece], [$piece]), VatSummary::credit([$piece, $piece], [$piece])];
        $this->assertSame($invoice, array_sum(array_map(fn (array $rows) => $rows[0]['vat_cents'], $credits)));
    }
}
