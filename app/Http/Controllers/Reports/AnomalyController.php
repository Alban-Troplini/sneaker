<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\RegisterSession;
use App\Models\SaleLine;
use App\Support\PageLinks;
use App\Support\Reports\AnomalyReport;
use App\Support\Reports\CsvTable;
use App\Support\Reports\ReportPeriod;
use App\Support\Reports\SalesReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Vendite senza giacenza o di articoli disattivati, e chiusure con una differenza.
 */
class AnomalyController extends Controller
{
    private const PER_PAGE = 25;

    public function __invoke(Request $request, AnomalyReport $report): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);

        if ($request->query('formato') === 'csv') {
            return $this->csv($period, SalesReport::snapshot(fn () => [
                ...$report->lines($period->range)->get()->map($this->line(...))->all(),
            ]), SalesReport::snapshot(fn () => [
                ...$report->closings($period->range)->with(['register', 'closer'])->get()->map($this->closing(...))->all(),
            ]));
        }

        return Inertia::render('reports/anomalies', SalesReport::snapshot(function () use ($report, $period): array {
            $lines = $report->lines($period->range)->paginate(self::PER_PAGE)->withQueryString();
            $closings = $report->closings($period->range)->with(['register', 'closer'])->paginate(self::PER_PAGE, pageName: 'chiusure')->withQueryString();

            return [
                'period' => $period->toArray(),
                'counts' => $report->counts($period->range),
                'cash' => $report->cashDifferences($period->range),
                'lines' => array_map($this->line(...), $lines->items()),
                'pagination' => PageLinks::from($lines),
                'closings' => array_map($this->closing(...), $closings->items()),
                'closings_pagination' => PageLinks::from($closings),
            ];
        }));
    }

    /**
     * @return array<string, mixed>
     */
    private function line(SaleLine $line): array
    {
        return [
            'id' => $line->id,
            'sale_id' => $line->sale_id,
            'sale_code' => $line->getAttribute('sale_code'),
            'sold_at' => CarbonImmutable::parse($line->getAttribute('sold_at'))->toIso8601String(),
            'seller' => $line->getAttribute('seller'),
            'register' => $line->getAttribute('register'),
            ...$line->variant->label(),
            'variant_code' => $line->variant->qr_code,
            'qty' => $line->qty,
            'stock_anomaly' => $line->stock_anomaly,
            'inactive' => $line->inactive,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function closing(RegisterSession $session): array
    {
        return [
            'id' => $session->id,
            'register' => $session->register->name,
            'closed_at' => $session->closed_at?->toIso8601String(),
            'closed_by' => $session->closer?->name,
            'expected_cents' => $session->expected_cents,
            'counted_cents' => $session->counted_cents,
        ];
    }

    /**
     * Tutte e due le cose in una tabella: in Excel si filtra sulla prima colonna.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<int, array<string, mixed>>  $closings
     */
    private function csv(ReportPeriod $period, array $lines, array $closings): StreamedResponse
    {
        $moment = fn (string $value) => CarbonImmutable::parse($value)->format('d/m/Y H:i');

        return CsvTable::download("anomalie-{$period->fileName()}", [
            'Anomalia', 'Data', 'Cassa', 'Persona', 'Vendita', 'Articolo', 'Colore', 'Taglia', 'Pezzi', 'Attesi', 'Contati', 'Differenza',
        ], [
            ...array_map(fn (array $line) => [
                implode(' e ', array_keys(array_filter(['Senza giacenza' => $line['stock_anomaly'], 'Disattivato' => $line['inactive']]))),
                $moment($line['sold_at']), $line['register'], $line['seller'], $line['sale_code'],
                "{$line['brand']} {$line['name']}", $line['color'], $line['size'], $line['qty'], null, null, null,
            ], array_values($lines)),
            ...array_map(fn (array $closing) => [
                'Differenza di cassa', $moment($closing['closed_at']), $closing['register'], $closing['closed_by'],
                null, null, null, null, null,
                CsvTable::euros($closing['expected_cents']), CsvTable::euros($closing['counted_cents']),
                CsvTable::euros($closing['counted_cents'] - $closing['expected_cents']),
            ], array_values($closings)),
        ]);
    }
}
