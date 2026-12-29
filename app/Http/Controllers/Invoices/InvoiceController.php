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
 * Le fatture emesse. L'elenco è dell'amministratore; ristampa e invio li fa
 * anche il venditore, per le proprie vendite.
 */
class InvoiceController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private InvoiceOverview $overview, private PrintService $prints, private SaleAccess $access) {}

    public function index(Request $request): Response
    {
        $search = $request->string('cerca')->trim()->limit(100, '')->toString();

        $invoices = Invoice::query()
            ->with('emails')
            ->when($search !== '', fn (Builder $query) => $this->search($query, $search))
            ->orderByDesc('year')
            ->orderByDesc('number')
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
        $this->authorizeSale($request, $invoice);

        try {
            $job = $this->prints->printInvoice($invoice, $this->access->register($request, $invoice->sale()->firstOrFail()), $request->user());
            $problem = $job->status === PrintStatus::Failed ? $job->error : null;
        } catch (PrintRefused $refused) {
            $problem = $refused->getMessage();
        }

        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => "Fattura {$invoice->label()} mandata alla stampante {$job->printer()->value('name')}."]
            : ['type' => 'error', 'message' => "Fattura non stampata. {$problem}"]);

        return back();
    }

    public function send(RecipientRequest $request, Invoice $invoice, InvoiceMailService $emails): RedirectResponse
    {
        $this->authorizeSale($request, $invoice);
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

    private function authorizeSale(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->sale !== null && $this->access->canSee($request, $invoice->sale), 403);
    }
}
