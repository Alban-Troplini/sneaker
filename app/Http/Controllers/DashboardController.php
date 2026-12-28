<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\PrintStatus;
use App\Models\PrintJob;
use App\Services\PrintService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Per ora segnala solo le stampe da controllare: il resto arriva con i report.
 */
class DashboardController extends Controller
{
    /** Le stampe più vecchie restano nell'elenco, ma non serve più segnalarle. */
    private const PRINT_DAYS = 7;

    public function __invoke(PrintService $prints): Response
    {
        return Inertia::render('dashboard', [
            // Arriva dopo la pagina: una cartella di rete spenta risponde lentamente.
            'prints' => Inertia::defer(function () use ($prints): ?array {
                if (! Gate::allows(Permission::PrintLabels->value)) {
                    return null;
                }

                $prints->syncPending();
                $recent = PrintJob::query()->where('sent_at', '>=', now()->subDays(self::PRINT_DAYS));

                return [
                    'failed' => (clone $recent)->where('status', PrintStatus::Failed)->count(),
                    'late' => (clone $recent)->late()->count(),
                ];
            }),
        ]);
    }
}
