<?php

namespace App\Http\Controllers\Invoices;

use App\Enums\EmailStatus;
use App\Enums\PrintStatus;
use App\Exceptions\PrintRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invoices\RecipientRequest;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Services\InvoiceMailService;
use App\Services\PrintService;
use App\Services\ShopMailService;
use App\Support\InvoiceOverview;
use App\Support\PageLinks;
use App\Support\SaleAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le fatture e le note di credito emesse. L'elenco è dell'amministratore;
 * ristampa e invio li fa anche il venditore, per le proprie vendite e i propri
 * resi.
 */
class InvoiceController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private InvoiceOverview $overview, private PrintService $prints, private SaleAccess $access) {}

    public function index(Request $request): Response
    {
        $search = $request->string('cerca')->trim()->limit(100, '')->toString();

        $invoices = Invoice::query()
            ->with(['emails', 'related'])
            ->when($search !== '', fn (Builder $query) => $this->search($query, $search))
            // Due serie nello stesso elenco: in ordine di emissione, non di numero.
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $printed = $this->prints->lastInvoices(array_column($invoices->items(), 'id'));
        $this->prints->sync($printed);
        $rows = array_map(fn (Invoice $invoice) => $this->overview->summary($invoice, $printed->get($invoice->id)), $invoices->items());

        return Inertia::render('invoices/index', [
            'invoices' => $rows,
            'pagination' => PageLinks::from($invoices),
            'search' => $search,
            'late_emails' => EmailLog::query()
                ->where('status', EmailStatus::Pending)
                ->where('created_at', '<=', now()->subMinutes(EmailLog::LATE_MINUTES))
                ->count(),
        ]);
    }

    public function show(Invoice $invoice, ShopMailService $mail): Response
    {
        return Inertia::render('invoices/show', [
            'invoice' => $this->overview->detail($invoice),
            'mail_ready' => $mail->isReady(),
        ]);
    }

    public function reprint(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($this->access->canSeeInvoice($request, $invoice), 403);

        try {
            $job = $this->prints->printInvoice($invoice, $this->access->register($request, $invoice->return ?? $invoice->sale()->firstOrFail()), $request->user());
            $problem = $job->status === PrintStatus::Failed ? $job->error : null;
        } catch (PrintRefused $refused) {
            $problem = $refused->getMessage();
        }

        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => "{$invoice->title()} mandata alla stampante {$job->printer()->value('name')}."]
            : ['type' => 'error', 'message' => "{$invoice->type->title()} non stampata. {$problem}"]);

        return back();
    }

    public function send(RecipientRequest $request, Invoice $invoice, InvoiceMailService $emails): RedirectResponse
    {
        abort_unless($this->access->canSeeInvoice($request, $invoice), 403);
        $emails->send($invoice, $request->recipient(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Email per {$request->recipient()} in coda: parte tra poco."]);

        return back();
    }

    /**
     * Un numero, "5/2027" oppure il nome del cliente.
     *
     * @param  Builder<Invoice>  $query
     */
    private function search(Builder $query, string $search): void
    {
        $name = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

        $query->where(function (Builder $query) use ($search, $name): void {
            $query->whereRaw("customer_name like ? escape '!'", [$name]);

            if (preg_match('#^(\d{1,9})(?:\s*/\s*(\d{4}))?$#', $search, $found) === 1) {
                $key = ['number' => (int) $found[1], ...(isset($found[2]) ? ['year' => (int) $found[2]] : [])];
                $query->orWhere(fn (Builder $query) => $query->where($key));
            }
        });
    }
}
