<?php

namespace App\Http\Controllers;

use App\Enums\PrintStatus;
use App\Exceptions\PrintRefused;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\PrintService;
use App\Services\ShopMailService;
use App\Support\InvoiceOverview;
use App\Support\PageLinks;
use App\Support\SaleAccess;
use App\Support\SaleOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le vendite fatte: ognuno vede le proprie, l'amministratore quelle di tutti.
 * Si leggono e si ristampano, non si cambiano.
 */
class SaleController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private SaleOverview $overview, private PrintService $prints, private SaleAccess $access, private InvoiceOverview $invoices) {}

    public function index(Request $request): Response
    {
        $all = $this->access->seesAll($request);

        $sales = Sale::query()
            ->with([...SaleOverview::RELATIONS, 'invoice'])
            ->withSum('lines as pieces', 'qty')
            ->withSum('returnLines as returned', 'qty')
            ->when(! $all, fn ($query) => $query->where('user_id', $request->user()->id))
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('sales/index', [
            'sales' => array_map(fn (Sale $sale) => [
                ...$this->overview->summary($sale),
                'pieces' => (int) $sale->getAttribute('pieces'),
                'returned' => (int) $sale->getAttribute('returned'),
                'invoice' => $sale->invoice?->label(),
            ], $sales->items()),
            'pagination' => PageLinks::from($sales),
            'all' => $all,
            // L'amministratore entrato con il PIN vede solo le proprie, finché non dà la password.
            'locked' => ! $all && $this->access->maySeeAll($request),
        ]);
    }

    /**
     * Passa dalla conferma della password e torna all'elenco, ora completo.
     */
    public function unlock(): RedirectResponse
    {
        return to_route('sales.index');
    }

    public function show(Request $request, Sale $sale, ShopMailService $mail): Response|RedirectResponse
    {
        if (! $this->access->canSee($request, $sale)) {
            abort_unless($this->access->maySeeAll($request) && $request->user()->password !== null, 403);

            return redirect()->guest(route('password.confirm'));
        }

        $receipt = $this->prints->lastReceipt($sale);
        $this->prints->sync($receipt === null ? [] : [$receipt]);

        return Inertia::render('sales/show', [
            'sale' => $this->overview->detail($sale, $receipt, fn (SaleReturn $return) => $this->access->canSeeReturn($request, $return)),
            'invoice' => $sale->invoice === null ? null : $this->invoices->detail($sale->invoice),
            // La fattura si aggiunge solo nello stesso giorno della vendita, e non dopo un reso.
            'can_invoice' => $sale->invoice === null && $sale->sold_at->isToday() && $sale->returns->isEmpty(),
            'mail_ready' => $mail->isReady(),
        ]);
    }

    /**
     * Stampa sulla cassa di questo dispositivo; se non ne ha una, su quella della vendita.
     */
    public function reprint(Request $request, Sale $sale): RedirectResponse
    {
        abort_unless($this->access->canSee($request, $sale), 403);

        $register = $this->access->register($request, $sale);

        try {
            $job = $this->prints->printReceipt($sale, $register, $request->user());
            $problem = $job->status === PrintStatus::Failed ? $job->error : null;
        } catch (PrintRefused $refused) {
            $problem = $refused->getMessage();
        }

        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => __('Ricevuta mandata alla stampante :printer.', ['printer' => $job->printer()->value('name')])]
            : ['type' => 'error', 'message' => __('Ricevuta non stampata. :problem', ['problem' => $problem])]);

        return to_route('sales.show', $sale);
    }
}
