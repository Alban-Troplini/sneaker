<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Reports\CsvTable;
use App\Support\Reports\Figures;
use App\Support\Reports\ReportPeriod;
use App\Support\Reports\SalesReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * I numeri di ogni venditore, in ordine di nome: niente classifica, posizioni o
 * quote. Le regole sul controllo dei dipendenti sono ancora da verificare con il
 * consulente del lavoro.
 */
class SellerController extends Controller
{
    public function __invoke(Request $request, SalesReport $report): Response|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);

        [$figures, $users] = SalesReport::snapshot(function () use ($report, $period): array {
            $figures = $report->bySeller($period->range);

            // Chi è stato disattivato resta, se nel periodo ha venduto o gli è tornato qualcosa.
            return [$figures, User::query()->whereKey(array_keys($figures))->orderBy('name')->orderBy('id')->get(['id', 'name', 'active'])];
        });
        $total = Figures::sum($figures);

        if ($request->query('formato') === 'csv') {
            $row = fn (string $name, Figures $own) => [
                $name,
                CsvTable::euros($own->netCents()),
                CsvTable::euros($own->soldCents),
                $own->returns,
                CsvTable::euros($own->returnedCents),
                $own->receipts(),
                $own->exchanges,
                CsvTable::euros($own->averageReceiptCents()),
                CsvTable::tenths($own->piecesPerReceiptTenths()),
            ];

            return CsvTable::download("venditori-{$period->fileName()}", [
                'Venditore', 'Incasso netto', 'Venduto', 'Resi', 'Reso', 'Scontrini', 'Vendite da cambi', 'Scontrino medio', 'Pezzi per scontrino',
            ], [
                ...$users->map(fn (User $user) => $row($user->name, $figures[$user->id]))->values()->all(),
                $row('Totale', $total),
            ]);
        }

        return Inertia::render('reports/sellers', [
            'period' => $period->toArray(),
            'sellers' => $users->map(fn (User $user) => [
                ...$user->only(['id', 'name', 'active']),
                ...$figures[$user->id]->toArray(),
            ]),
            'total' => $total->toArray(),
        ]);
    }
}
