<?php

namespace App\Http\Controllers\Reports;

use App\Enums\MarginView;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Support\CategoryTree;
use App\Support\PageLinks;
use App\Support\Reports\CsvTable;
use App\Support\Reports\MarginFigures;
use App\Support\Reports\MarginReport;
use App\Support\Reports\ReportPeriod;
use App\Support\Reports\SalesReport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * I margini per categoria, marca e prodotto. La rotta chiede `costs.view` oltre a
 * `reports.all`: qui arriva solo chi può vedere i costi.
 */
class MarginController extends Controller
{
    private const PER_PAGE = 50;

    public function __invoke(Request $request, MarginReport $margins, CategoryTree $categories): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);
        $view = $request->query('vista');
        $view = (is_string($view) ? MarginView::tryFrom($view) : null) ?? MarginView::Category;
        $categoryId = $request->integer('categoria');
        $categoryId = $categories->has($categoryId) ? $categoryId : null;
        $brands = Brand::query()->orderBy('name')->get(['id', 'name']);
        $brandId = $brands->find($request->integer('marca'))?->id;

        ['rows' => $rows, 'total' => $total] = SalesReport::snapshot(fn () => $margins->of($period->range, $view, $categoryId, $brandId));

        if ($request->query('formato') === 'csv') {
            return $this->csv($period, $view, $rows, $total);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = (new LengthAwarePaginator(array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($rows), self::PER_PAGE, $page, ['path' => $request->url()]))
            ->withQueryString();

        return Inertia::render('reports/margins', [
            'period' => $period->toArray(),
            'rows' => array_map(fn (array $row) => [...$row, 'figures' => $row['figures']->toArray()], $paginator->items()),
            'pagination' => PageLinks::from($paginator),
            'total' => $total->toArray(),
            'filters' => ['vista' => $view->value, 'categoria' => $categoryId, 'marca' => $brandId],
            // Dalla più grande a quella aperta, per tornare indietro.
            'path' => $categoryId === null ? [] : array_map(
                fn (int $id) => ['id' => $id, 'name' => $categories->name($id)],
                array_reverse($categories->withAncestors($categoryId)),
            ),
            'categories' => $categories->options(),
            'brands' => $brands,
        ]);
    }

    /**
     * @param  list<array{id: int, label: string, detail: string|null, own: bool, drill: bool, figures: MarginFigures}>  $rows
     */
    private function csv(ReportPeriod $period, MarginView $view, array $rows, MarginFigures $total): StreamedResponse
    {
        $isProduct = $view === MarginView::Product;
        $row = fn (string $label, ?string $detail, MarginFigures $figures) => [
            $label,
            ...($isProduct ? [$detail] : []),
            $figures->pieces,
            CsvTable::euros($figures->grossCents),
            CsvTable::euros($figures->revenueCents),
            CsvTable::euros($figures->costCents),
            CsvTable::euros($figures->marginCents()),
            CsvTable::tenths($figures->marginTenths()),
            $figures->unknownPieces,
            CsvTable::euros($figures->unknownCents),
        ];

        return CsvTable::download("margini-{$view->value}-{$period->fileName()}", [
            ['categoria' => 'Categoria', 'marca' => 'Marca', 'prodotto' => 'Prodotto'][$view->value],
            ...($isProduct ? ['Marca e categoria'] : []),
            'Pezzi', 'Incasso netto', 'Ricavo senza IVA', 'Costo', 'Margine', 'Margine %', 'Pezzi senza costo', 'Incasso senza costo',
        ], [
            ...array_map(fn (array $line) => $row($line['label'].($line['own'] ? ' (senza sottocategoria)' : ''), $line['detail'], $line['figures']), $rows),
            $row('Totale', null, $total),
        ]);
    }
}
