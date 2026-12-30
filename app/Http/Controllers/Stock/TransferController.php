<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\TransferRequest;
use App\Models\Transfer;
use App\Models\TransferLine;
use App\Services\TransferService;
use App\Support\PageLinks;
use App\Support\StockOverview;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trasferimenti tra sedi. Li usano anche i venditori: niente costi.
 */
class TransferController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): Response
    {
        $transfers = Transfer::query()
            ->with(['from', 'to', 'user'])
            ->withSum('lines as pieces', 'qty')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('transfers/index', [
            'transfers' => array_map(fn (Transfer $transfer) => [
                ...$this->summary($transfer),
                'pieces' => (int) $transfer->getAttribute('pieces'),
            ], $transfers->items()),
            'pagination' => PageLinks::from($transfers),
        ]);
    }

    public function create(StockOverview $overview): Response
    {
        return Inertia::render('transfers/form', ['locations' => $overview->locations()]);
    }

    public function store(TransferRequest $request, TransferService $transfers): RedirectResponse
    {
        $transfer = $transfers->transfer(
            $request->location('from_location_id'),
            $request->location('to_location_id'),
            $request->quantities(),
            $request->user(),
            $request->boolean('accept_shortage'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Trasferimento registrato: le giacenze sono aggiornate.')]);

        return to_route('transfers.show', $transfer);
    }

    public function show(Transfer $transfer): Response
    {
        return Inertia::render('transfers/show', [
            'transfer' => $this->summary($transfer),
            'rows' => $transfer->lines()
                ->with(['variant.size', 'variant.product.brand'])
                ->get()
                ->sortBy([['variant.product.name', 'asc'], ['variant.color', 'asc'], ['variant.size.sort_order', 'asc']])
                ->map(fn (TransferLine $line) => [
                    'id' => $line->id,
                    ...$line->variant->label(),
                    'qty' => $line->qty,
                ])
                ->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Transfer $transfer): array
    {
        return [
            'id' => $transfer->id,
            'from' => $transfer->from->title(),
            'to' => $transfer->to->title(),
            'user' => $transfer->user->name,
            'created_at' => $transfer->created_at->toIso8601String(),
        ];
    }
}
