<?php

namespace App\Http\Controllers\Stock;

use App\Enums\StockCountStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StockCountLinesRequest;
use App\Models\Location;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockLevel;
use App\Services\StockCountService;
use App\Support\PageLinks;
use App\Support\StockOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inventari: si contano i pezzi di una sede, si vedono le differenze e si conferma.
 */
class StockCountController extends Controller
{
    private const PER_PAGE = 25;

    private const MAX_UNCOUNTED = 50;

    public function __construct(private StockCountService $counts) {}

    public function index(StockOverview $overview): Response
    {
        $counts = StockCount::query()
            ->with(['location', 'user'])
            ->withCount('lines')
            // "aperto" viene prima di "confermato": in cima resta ciò che è da finire.
            ->orderBy('status')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('stock-counts/index', [
            'counts' => array_map(fn (StockCount $count) => [
                ...$this->summary($count),
                'counted' => (int) $count->getAttribute('lines_count'),
            ], $counts->items()),
            'pagination' => PageLinks::from($counts),
            'locations' => $overview->locations(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['location_id' => ['bail', 'required', 'integer', Rule::in(Location::query()->pluck('id'))]],
            ['location_id.required' => 'Scegli la sede da contare.'],
        );

        $count = $this->counts->open(Location::query()->whereKey($data['location_id'])->firstOrFail(), $request->user());

        if (! $count->wasRecentlyCreated) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Per questa sede c\'è già un inventario aperto: continua da qui.']);
        }

        return to_route('stock-counts.show', $count);
    }

    public function show(StockCount $count): Response
    {
        $lines = $count->lines()->with(['variant.size', 'variant.product.brand'])->get();
        // Per un inventario chiuso le giacenze di oggi non servono più.
        $current = $count->isConfirmed() ? null : StockLevel::query()
            ->where('location_id', $count->location_id)
            ->whereIn('variant_id', $count->lines()->select('variant_id'))
            ->pluck('qty', 'variant_id');
        $uncounted = $this->counts->uncounted($count);

        return Inertia::render('stock-counts/show', [
            'count' => $this->summary($count),
            'lines' => $lines
                ->sortBy([['variant.product.name', 'asc'], ['variant.color', 'asc'], ['variant.size.sort_order', 'asc']])
                ->map(fn (StockCountLine $line) => [
                    'variant_id' => $line->variant_id,
                    ...$line->variant->label(),
                    'expected' => $line->expected_qty,
                    'counted' => $line->counted_qty,
                    'current' => $current === null ? null : (int) $current->get($line->variant_id, 0),
                ])
                ->values(),
            'uncounted' => $count->isConfirmed() ? [] : (clone $uncounted)
                ->with(['variant.size', 'variant.product.brand'])
                ->orderBy('variant_id')
                ->limit(self::MAX_UNCOUNTED)
                ->get()
                ->map(fn (StockLevel $level) => [
                    'variant_id' => $level->variant_id,
                    ...$level->variant->label(),
                    'expected' => $level->qty,
                ]),
            'uncounted_total' => $count->isConfirmed() ? 0 : $uncounted->count(),
        ]);
    }

    public function update(StockCountLinesRequest $request, StockCount $count): RedirectResponse
    {
        $this->counts->count($count, $request->counted());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta salvata.']);

        return to_route('stock-counts.show', $count);
    }

    /**
     * Segna a zero una variante non contata oppure, senza `variant_id`, tutte.
     */
    public function zero(Request $request, StockCount $count): RedirectResponse
    {
        $data = $request->validate(['variant_id' => ['nullable', 'integer']]);

        $this->counts->zeroUncounted($count, isset($data['variant_id']) ? [(int) $data['variant_id']] : null);

        return to_route('stock-counts.show', $count);
    }

    public function confirm(Request $request, StockCount $count): RedirectResponse
    {
        if (! $count->isConfirmed() && $count->lines()->doesntExist()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Prima conta almeno un articolo.']);

            return to_route('stock-counts.show', $count);
        }

        $this->counts->confirm($count, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inventario confermato: le giacenze sono aggiornate.']);

        return to_route('stock-counts.show', $count);
    }

    public function destroy(StockCount $count): RedirectResponse
    {
        $this->counts->delete($count);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inventario eliminato: le giacenze non sono cambiate.']);

        return to_route('stock-counts.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(StockCount $count): array
    {
        return [
            'id' => $count->id,
            'location_id' => $count->location_id,
            'location' => $count->location->title(),
            'user' => $count->user->name,
            'confirmed' => $count->status === StockCountStatus::Confirmed,
            'created_at' => $count->created_at->toIso8601String(),
            'closed_at' => $count->closed_at?->toIso8601String(),
        ];
    }
}
