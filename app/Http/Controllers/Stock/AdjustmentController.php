<?php

namespace App\Http\Controllers\Stock;

use App\Enums\MovementReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\AdjustmentRequest;
use App\Models\StockMovement;
use App\Services\AdjustmentService;
use App\Support\PageLinks;
use App\Support\StockOverview;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rettifiche delle giacenze: quelle fatte a mano e quelle nate dagli inventari.
 */
class AdjustmentController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): Response
    {
        $movements = StockMovement::query()
            ->where('reason', MovementReason::Adjustment)
            ->with(['variant.size', 'variant.product.brand', 'location', 'user'])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('adjustments/index', [
            'adjustments' => array_map(fn (StockMovement $movement) => [
                'id' => $movement->id,
                ...$movement->variant->label(),
                'location' => $movement->location->title(),
                'qty' => $movement->qty,
                'motive' => $movement->note,
                'user' => $movement->user->name,
                'created_at' => $movement->created_at->toIso8601String(),
            ], $movements->items()),
            'pagination' => PageLinks::from($movements),
        ]);
    }

    public function create(StockOverview $overview): Response
    {
        return Inertia::render('adjustments/form', ['locations' => $overview->locations()]);
    }

    public function store(AdjustmentRequest $request, AdjustmentService $adjustments): RedirectResponse
    {
        $adjustments->adjust(
            $request->location('location_id'),
            $request->signedQuantities(),
            $request->validated('motive'),
            $request->user(),
            $request->boolean('accept_shortage'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rettifica registrata: le giacenze sono aggiornate.']);

        return to_route('adjustments.index');
    }
}
