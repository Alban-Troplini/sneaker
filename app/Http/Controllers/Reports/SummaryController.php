<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Support\Reports\ClosingCheck;
use App\Support\Reports\CsvTable;
use App\Support\Reports\Figures;
use App\Support\Reports\ReportPeriod;
use App\Support\Reports\ReturnReport;
use App\Support\Reports\SalesReport;
use App\Support\Reports\Timeline;
use App\Support\SaleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Le vendite di un periodo: l'amministratore quelle di tutti, con il controllo
 * delle chiusure; il venditore solo le proprie, senza niente degli altri.
 */
class SummaryController extends Controller
{
    public function index(Request $request, SaleAccess $access, SalesReport $report, ReturnReport $returns, ClosingCheck $check): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);
        $all = $access->seesAll($request);
        $sellerId = $all ? null : $request->user()->id;

        if ($request->query('formato') === 'csv') {
            return $this->csv($period, SalesReport::snapshot(fn () => Timeline::of($report, $period->range, $sellerId)), $all);
        }

        return Inertia::render('reports/index', SalesReport::snapshot(function () use ($request, $access, $report, $returns, $check, $period, $all, $sellerId): array {
            $timeline = Timeline::of($report, $period->range, $sellerId);
            $total = $timeline->total();

            return [
                'period' => $period->toArray(),
                'figures' => $total->toArray(),
                'previous' => $period->previous === null ? null : $report->total($period->previous, $sellerId)->toArray(),
                'timeline' => [
                    'unit' => $timeline->unit,
                    'rows' => array_map(fn (string $key, Figures $figures) => [
                        'key' => $key,
                        'label' => $timeline->label($key),
                        'net_cents' => $figures->netCents(),
                        'sales' => $figures->sales,
                        'returns' => $figures->returns,
                    ], array_keys($timeline->figures), $timeline->figures),
                ],
                'reasons' => $returns->reasons($period->range, $sellerId),
                // Da qui in giù solo per chi vede tutto: sono numeri del negozio.
                'money' => $all ? $total->money() : null,
                'check' => $all ? $check->of($period->range, $total) : null,
                'all' => $all,
                // L'amministratore entrato con il PIN vede solo i suoi, finché non dà la password.
                'locked' => ! $all && $access->maySeeAll($request),
            ];
        }));
    }

    /**
     * Passa dalla conferma della password e torna allo stesso periodo, ora di tutti.
     */
    public function unlock(Request $request): RedirectResponse
    {
        return to_route('reports.index', ReportPeriod::fromRequest($request)->query());
    }

    private function csv(ReportPeriod $period, Timeline $timeline, bool $all): StreamedResponse
    {
        $row = fn (string $label, Figures $figures) => [
            $label,
            $figures->sales,
            $figures->exchanges,
            CsvTable::euros($figures->soldCents),
            $figures->returns,
            CsvTable::euros($figures->returnedCents),
            CsvTable::euros($figures->netCents()),
            ...($all ? array_map(CsvTable::euros(...), array_values($figures->money())) : []),
        ];

        return CsvTable::download("report-{$period->fileName()}", [
            ['ora' => __('Ora'), 'giorno' => __('Giorno'), 'mese' => __('Mese')][$timeline->unit],
            __('Vendite'), __('Di cui da cambi'), __('Venduto'), __('Resi'), __('Reso [valore]'), __('Incasso netto'),
            ...($all ? [__('Incassato'), __('Rimborsato'), __('Contanti netti'), __('Carta netta'), __('Cambi coperti da resi')] : []),
        ], [
            ...array_map(fn (string $key, Figures $figures) => $row($timeline->csvLabel($key), $figures), array_keys($timeline->figures), array_values($timeline->figures)),
            $row(__('Totale'), $timeline->total()),
        ]);
    }
}
