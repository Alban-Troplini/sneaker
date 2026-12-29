<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\PrintStatus;
use App\Exceptions\PrintRefused;
use App\Http\Controllers\Till\TillController;
use App\Http\Middleware\RequirePasswordAfterPin;
use App\Models\Register;
use App\Models\Sale;
use App\Services\PrintService;
use App\Support\PageLinks;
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

    public function __construct(private SaleOverview $overview, private PrintService $prints) {}

    public function index(Request $request): Response
    {
        $all = $this->seesAll($request);

        $sales = Sale::query()
            ->with(SaleOverview::RELATIONS)
            ->withSum('lines as pieces', 'qty')
            ->when(! $all, fn ($query) => $query->where('user_id', $request->user()->id))
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('sales/index', [
            'sales' => array_map(fn (Sale $sale) => [
                ...$this->overview->summary($sale),
                'pieces' => (int) $sale->getAttribute('pieces'),
            ], $sales->items()),
            'pagination' => PageLinks::from($sales),
            'all' => $all,
            // L'amministratore entrato con il PIN vede solo le proprie, finché non dà la password.
            'locked' => ! $all && $this->maySeeAll($request),
        ]);
    }

    /**
     * Passa dalla conferma della password e torna all'elenco, ora completo.
     */
    public function unlock(): RedirectResponse
    {
        return to_route('sales.index');
    }

    public function show(Request $request, Sale $sale): Response|RedirectResponse
    {
        if (! $this->canSee($request, $sale)) {
            abort_unless($this->maySeeAll($request) && $request->user()->password !== null, 403);

            return redirect()->guest(route('password.confirm'));
        }

        $receipt = $this->prints->lastReceipt($sale);
        $this->prints->sync($receipt === null ? [] : [$receipt]);

        return Inertia::render('sales/show', ['sale' => $this->overview->detail($sale, $receipt)]);
    }

    /**
     * Stampa sulla cassa di questo dispositivo; se non ne ha una, su quella della vendita.
     */
    public function reprint(Request $request, Sale $sale): RedirectResponse
    {
        abort_unless($this->canSee($request, $sale), 403);

        $register = Register::query()->where('active', true)->find((int) $request->cookie(TillController::COOKIE))
            ?? $sale->session->register;

        try {
            $job = $this->prints->printReceipt($sale, $register, $request->user());
            $problem = $job->status === PrintStatus::Failed ? $job->error : null;
        } catch (PrintRefused $refused) {
            $problem = $refused->getMessage();
        }

        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => "Ricevuta mandata alla stampante {$job->printer()->value('name')}."]
            : ['type' => 'error', 'message' => "Ricevuta non stampata. {$problem}"]);

        return to_route('sales.show', $sale);
    }

    private function canSee(Request $request, Sale $sale): bool
    {
        return $sale->user_id === $request->user()->id || $this->seesAll($request);
    }

    private function seesAll(Request $request): bool
    {
        return $this->maySeeAll($request) && RequirePasswordAfterPin::isUnlocked($request);
    }

    private function maySeeAll(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::ViewAllReports);
    }
}
