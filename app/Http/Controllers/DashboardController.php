<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\PrintStatus;
use App\Enums\ReportPeriodKind;
use App\Models\PrintJob;
use App\Models\RegisterSession;
use App\Services\PrintService;
use App\Support\LowStock;
use App\Support\Reports\AnomalyReport;
use App\Support\Reports\ReportPeriod;
use App\Support\Reports\SalesReport;
use App\Support\Server\BackupStatus;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La giornata in un colpo d'occhio. Ogni riquadro porta alla pagina con il
 * dettaglio, che usa gli stessi conti.
 */
class DashboardController extends Controller
{
    /** Stampe e anomalie più vecchie restano nei loro elenchi, ma non serve più segnalarle. */
    private const RECENT_DAYS = 7;

    public function __invoke(PrintService $prints, SalesReport $report, AnomalyReport $anomalies, LowStock $lowStock, BackupStatus $backups): Response
    {
        return Inertia::render('dashboard', [
            // Li può risolvere solo chi gestisce il server.
            'backup_problems' => Gate::allows(Permission::ManageSettings->value) ? $backups->problems() : [],
            ...SalesReport::snapshot(function () use ($report, $anomalies, $lowStock): array {
                $today = ReportPeriod::of(ReportPeriodKind::Today);
                $recent = ReportPeriod::between(now()->toImmutable()->subDays(self::RECENT_DAYS - 1), now()->toImmutable());

                return [
                    'today' => $report->total($today->range)->toArray(),
                    'previous' => $today->previous === null ? null : $report->total($today->previous)->toArray(),
                    'previous_label' => $today->toArray()['previous_label'],
                    'open_registers' => RegisterSession::query()->open()->with('register')->orderBy('opened_at')->get()
                        ->map(fn (RegisterSession $session) => [
                            'id' => $session->id,
                            'name' => $session->register->name,
                            'opened_at' => $session->opened_at->toIso8601String(),
                            // Aperta da un giorno prima: di solito qualcuno ha dimenticato di chiuderla.
                            'old' => ! $session->opened_at->isToday(),
                        ]),
                    // Vuoto se nessun articolo ha una soglia: è diverso da zero.
                    'low_stock' => $lowStock->counts(),
                    'anomalies' => [
                        ...$anomalies->counts($recent->range),
                        'closings' => $anomalies->cashDifferences($recent->range)['closings'],
                        'days' => self::RECENT_DAYS,
                        'query' => $recent->query(),
                    ],
                ];
            }),
            // Arriva dopo la pagina: una cartella di rete spenta risponde lentamente.
            'prints' => Inertia::defer(function () use ($prints): ?array {
                if (! Gate::allows(Permission::PrintLabels->value)) {
                    return null;
                }

                $prints->syncPending();
                $recent = PrintJob::query()->where('sent_at', '>=', now()->subDays(self::RECENT_DAYS));

                return [
                    'failed' => (clone $recent)->where('status', PrintStatus::Failed)->count(),
                    'late' => (clone $recent)->late()->count(),
                    'pending' => (clone $recent)->where('status', PrintStatus::Pending)->count(),
                ];
            }),
        ]);
    }
}
