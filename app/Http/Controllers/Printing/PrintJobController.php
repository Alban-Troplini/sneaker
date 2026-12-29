<?php

namespace App\Http\Controllers\Printing;

use App\Enums\PrintedDocument;
use App\Enums\PrintStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PrintJob;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\PrintService;
use App\Support\PageLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le stampe con il loro stato, letto dalla cartella ogni volta che si apre o si
 * aggiorna l'elenco.
 */
class PrintJobController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private PrintService $prints) {}

    public function index(): Response
    {
        $this->prints->syncPending();

        $jobs = PrintJob::query()
            ->with(['printer', 'user'])
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        // Anche quelle in errore: qualcuno può aver rimesso il file nella cartella.
        $this->prints->sync($jobs->items());

        $codes = Sale::query()
            ->whereKey(collect($jobs->items())->where('document_type', PrintedDocument::Receipt)->pluck('document_id'))
            ->pluck('code', 'id');

        $invoices = Invoice::query()
            ->whereKey(collect($jobs->items())->where('document_type', PrintedDocument::Invoice)->pluck('document_id'))
            ->get(['id', 'type', 'number', 'year'])
            ->keyBy('id');

        $returns = SaleReturn::query()
            ->whereKey(collect($jobs->items())->where('document_type', PrintedDocument::Return)->pluck('document_id'))
            ->pluck('code', 'id');

        return Inertia::render('prints/index', [
            'jobs' => array_map(fn (PrintJob $job) => [
                'id' => $job->id,
                'document' => $job->document_type->value,
                'document_id' => $job->document_id,
                'sale_code' => $job->document_type === PrintedDocument::Receipt ? $codes->get($job->document_id) : null,
                'invoice' => $job->document_type === PrintedDocument::Invoice ? $invoices->get($job->document_id)?->label() : null,
                'credit_note' => $job->document_type === PrintedDocument::Invoice && $invoices->get($job->document_id)?->isCreditNote() === true,
                'return_code' => $job->document_type === PrintedDocument::Return ? $returns->get($job->document_id) : null,
                'pages' => $job->pages(),
                'printer' => $job->printer->name,
                'user' => $job->user->name,
                'file_name' => $job->file_name,
                'sent_at' => $job->sent_at->toIso8601String(),
                'status' => $job->status->value,
                'late' => $job->isLate(),
                'error' => $job->error,
            ], $jobs->items()),
            'pagination' => PageLinks::from($jobs),
            'pending' => PrintJob::query()->where('status', PrintStatus::Pending)->exists(),
            'late' => PrintJob::query()->late()->count(),
            'folder_problem' => $this->prints->folderProblem(),
        ]);
    }

    public function repeat(Request $request, PrintJob $job): RedirectResponse
    {
        $job = $this->prints->repeat($job, $request->user());

        Inertia::flash('toast', $job->status === PrintStatus::Failed
            ? ['type' => 'error', 'message' => 'Stampa non riuscita: '.$job->error]
            : ['type' => 'success', 'message' => 'Stampa mandata di nuovo.']);

        return to_route('prints.index');
    }

    public function cancel(PrintJob $job): RedirectResponse
    {
        $this->prints->cancel($job);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stampa annullata.']);

        return to_route('prints.index');
    }
}
