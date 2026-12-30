<?php

namespace App\Support\Reports;

use App\Enums\ReturnOutcome;
use App\Enums\ReturnReason;
use App\Models\Product;
use App\Support\RatingStats;

/**
 * Quanti resi, per quanto e perché. I totali sono quelli di `SalesReport`; qui ci
 * sono i dettagli che ha solo un reso.
 */
class ReturnReport
{
    public function __construct(private SalesReport $report) {}

    /**
     * Un reso può avere più motivi: qui si contano i pezzi. Con `$sellerId` i resi
     * delle sue vendite, chiunque li abbia registrati.
     *
     * @return list<array{reason: string, pieces: int, value_cents: int}> tutti i motivi, anche a zero
     */
    public function reasons(DateRange $range, ?int $sellerId = null): array
    {
        $rows = $this->report->returnsIn($range, $sellerId)
            ->join('return_lines', 'return_lines.return_id', '=', 'returns.id')
            ->selectRaw('return_lines.reason, sum(return_lines.qty) as pieces, sum(return_lines.qty * return_lines.unit_price_cents) as value')
            ->groupBy('return_lines.reason')
            ->get()
            ->keyBy('reason');

        return array_map(fn (ReturnReason $reason) => [
            'reason' => $reason->value,
            'pieces' => (int) ($rows->get($reason->value)->pieces ?? 0),
            'value_cents' => (int) ($rows->get($reason->value)->value ?? 0),
        ], ReturnReason::cases());
    }

    /**
     * @return array<string, int> quanti rimborsi e quanti cambi
     */
    public function outcomes(DateRange $range): array
    {
        $rows = $this->report->returnsIn($range)
            ->selectRaw('returns.outcome, count(*) as returns')
            ->groupBy('returns.outcome')
            ->pluck('returns', 'outcome');

        return array_combine(
            array_column(ReturnOutcome::cases(), 'value'),
            array_map(fn (ReturnOutcome $outcome) => (int) $rows->get($outcome->value, 0), ReturnOutcome::cases()),
        );
    }

    /**
     * I prodotti tornati nel periodo per un difetto. La percentuale è quella di
     * RatingStats, da sempre e su tutte le vendite: solo per chi ha `ratings.manage`.
     *
     * @return list<array<string, mixed>>
     */
    public function defects(DateRange $range, RatingStats $stats): array
    {
        $pieces = $this->report->returnsIn($range)
            ->join('return_lines', 'return_lines.return_id', '=', 'returns.id')
            ->join('sale_lines', 'sale_lines.id', '=', 'return_lines.sale_line_id')
            ->join('variants', 'variants.id', '=', 'sale_lines.variant_id')
            ->where('return_lines.reason', ReturnReason::Defect->value)
            ->selectRaw('variants.product_id, sum(return_lines.qty) as pieces')
            ->groupBy('variants.product_id')
            ->pluck('pieces', 'product_id');
        $products = Product::query()->with('brand')->whereKey($pieces->keys()->all())->orderBy('name')->orderBy('id')->get();
        $rates = $stats->defects($products);

        return array_values($products
            ->sortByDesc(fn (Product $product) => (int) $pieces[$product->id])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
                'pieces' => (int) $pieces[$product->id],
                'defects' => $rates[$product->id]->toArray(),
            ])
            ->all());
    }
}
