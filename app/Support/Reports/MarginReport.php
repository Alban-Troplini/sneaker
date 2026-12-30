<?php

namespace App\Support\Reports;

use App\Enums\MarginView;
use App\Models\Brand;
use App\Models\Product;
use App\Support\CategoryTree;
use Illuminate\Database\Query\Builder;

/**
 * I margini di un periodo per categoria, marca o prodotto. Solo per chi ha
 * `costs.view`.
 *
 * Prezzo, IVA e costo sono quelli scritti nella riga di vendita e copiati nel
 * reso: ciò che cambia dopo nel catalogo non tocca il passato. Categoria e marca
 * invece sono quelle di adesso, perché la vendita non le salva.
 *
 * Una categoria comprende le sue sottocategorie. Ogni livello divide le stesse
 * vendite senza ripeterle: ciò che sta proprio nella categoria aperta, e non in
 * una sottocategoria, ha una riga sua.
 */
class MarginReport
{
    /** Al centesimo più vicino, per un pezzo: i pezzi poi si moltiplicano. */
    private const NET = 'round(lines.unit_price_cents * 100.0 / (100 + lines.vat_rate))';

    private const COST = 'round(lines.unit_cost * 100)';

    public function __construct(private SalesReport $report, private CategoryTree $categories) {}

    /**
     * @return array{rows: list<array{id: int, label: string, detail: string|null, own: bool, drill: bool, figures: MarginFigures}>, total: MarginFigures}
     */
    public function of(DateRange $range, MarginView $view, ?int $categoryId = null, ?int $brandId = null): array
    {
        $products = Product::query()
            ->toBase()
            ->select(['id', 'name', 'brand_id', 'category_id'])
            ->when($categoryId !== null, fn (Builder $query) => $query->whereIn('category_id', $this->categories->withDescendants((int) $categoryId)))
            ->when($brandId !== null, fn (Builder $query) => $query->where('brand_id', $brandId))
            ->get()
            ->keyBy('id');
        $figures = array_intersect_key($this->byProduct($range), $products->all());
        $brands = Brand::query()->pluck('name', 'id');

        $groups = [];
        $total = new MarginFigures;

        foreach ($figures as $id => $own) {
            $product = $products[$id];
            $key = match ($view) {
                MarginView::Category => $this->step((int) $product->category_id, $categoryId),
                MarginView::Brand => (int) $product->brand_id,
                MarginView::Product => $id,
            };
            $groups[$key] = ($groups[$key] ?? new MarginFigures)->plus($own);
            $total = $total->plus($own);
        }

        $rows = [];

        foreach ($groups as $id => $group) {
            $own = $view === MarginView::Category && $id === $categoryId;
            $rows[] = [
                'id' => $id,
                'label' => match ($view) {
                    MarginView::Category => $this->categories->name($id),
                    MarginView::Brand => (string) $brands[$id],
                    MarginView::Product => $products[$id]->name,
                },
                'detail' => $view === MarginView::Product
                    ? $brands[$products[$id]->brand_id].' · '.$this->categories->path((int) $products[$id]->category_id)
                    : null,
                'own' => $own,
                'drill' => $view === MarginView::Category && ! $own && count($this->categories->withDescendants($id)) > 1,
                'figures' => $group,
            ];
        }

        // Prima chi rende di più; chi non ha un margine sta in fondo.
        usort($rows, fn (array $a, array $b) => [$b['figures']->marginCents() ?? PHP_INT_MIN, $b['figures']->grossCents, $a['label'], $a['id']]
            <=> [$a['figures']->marginCents() ?? PHP_INT_MIN, $a['figures']->grossCents, $b['label'], $b['id']]);

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * @return array<int, MarginFigures> per id del prodotto
     */
    private function byProduct(DateRange $range): array
    {
        $sold = $this->sum($this->report->salesIn($range)
            ->join('sale_lines as lines', 'lines.sale_id', '=', 'sales.id')
            ->join('variants', 'variants.id', '=', 'lines.variant_id'));
        $returned = $this->sum($this->report->returnsIn($range)
            ->join('return_lines as lines', 'lines.return_id', '=', 'returns.id')
            ->join('sale_lines', 'sale_lines.id', '=', 'lines.sale_line_id')
            ->join('variants', 'variants.id', '=', 'sale_lines.variant_id'));

        foreach ($returned as $id => $figures) {
            $sold[$id] = ($sold[$id] ?? new MarginFigures)->plus($figures, -1);
        }

        return $sold;
    }

    /**
     * @return array<int, MarginFigures>
     */
    private function sum(Builder $query): array
    {
        return $query
            ->groupBy('variants.product_id')
            ->select('variants.product_id')
            ->selectRaw('sum(lines.qty) as pieces, sum(lines.qty * lines.unit_price_cents) as gross')
            ->selectRaw('sum(case when lines.unit_cost > 0 then lines.qty * '.self::NET.' else 0 end) as revenue')
            ->selectRaw('sum(case when lines.unit_cost > 0 then lines.qty * '.self::COST.' else 0 end) as cost')
            ->selectRaw('sum(case when lines.unit_cost > 0 then 0 else lines.qty end) as unknown_pieces')
            ->selectRaw('sum(case when lines.unit_cost > 0 then 0 else lines.qty * lines.unit_price_cents end) as unknown_gross')
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->product_id => new MarginFigures(
                (int) $row->pieces,
                (int) $row->gross,
                (int) $row->revenue,
                (int) $row->cost,
                (int) $row->unknown_pieces,
                (int) $row->unknown_gross,
            )])
            ->all();
    }

    /**
     * In quale riga va una categoria: quella subito sotto la categoria aperta, o
     * la categoria aperta stessa.
     */
    private function step(int $id, ?int $open): int
    {
        $path = $this->categories->withAncestors($id);

        $position = $open === null ? count($path) : (int) array_search($open, $path, true);

        return $path[max(0, $position - 1)] ?? $id;
    }
}
