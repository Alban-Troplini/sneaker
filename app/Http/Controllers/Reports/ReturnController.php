<?php

namespace App\Http\Controllers\Reports;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Support\DefectRate;
use App\Support\RatingStats;
use App\Support\Reports\CsvTable;
use App\Support\Reports\ReportPeriod;
use App\Support\Reports\ReturnReport;
use App\Support\Reports\SalesReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * I resi di un periodo: numero, valore e motivi.
 */
class ReturnController extends Controller
{
    public function __invoke(Request $request, SalesReport $report, ReturnReport $returns): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);

        if ($request->query('formato') === 'csv') {
            return $this->csv($period, SalesReport::snapshot(fn () => $returns->reasons($period->range)));
        }

        return Inertia::render('reports/returns', SalesReport::snapshot(fn () => [
            'period' => $period->toArray(),
            'figures' => $report->total($period->range)->toArray(),
            'previous' => $period->previous === null ? null : $report->total($period->previous)->toArray(),
            'reasons' => $returns->reasons($period->range),
            'outcomes' => $returns->outcomes($period->range),
            'defects' => Gate::allows(Permission::ManageRatings->value)
                ? $returns->defects($period->range, app(RatingStats::class))
                : null,
            'reliable_from' => DefectRate::RELIABLE_FROM,
        ]));
    }

    /**
     * @param  list<array{reason: string, pieces: int, value_cents: int}>  $reasons
     */
    private function csv(ReportPeriod $period, array $reasons): StreamedResponse
    {
        return CsvTable::download("resi-{$period->fileName()}", ['Motivo', 'Pezzi', 'Valore'], [
            ...array_map(fn (array $row) => [ucfirst($row['reason']), $row['pieces'], CsvTable::euros($row['value_cents'])], $reasons),
            ['Totale', array_sum(array_column($reasons, 'pieces')), CsvTable::euros((int) array_sum(array_column($reasons, 'value_cents')))],
        ]);
    }
}
