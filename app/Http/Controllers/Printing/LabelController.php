<?php

namespace App\Http\Controllers\Printing;

use App\Enums\PrinterType;
use App\Enums\PrintStatus;
use App\Enums\ReceiptStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Printing\LabelsRequest;
use App\Models\GoodsReceipt;
use App\Models\Printer;
use App\Models\Product;
use App\Services\PrintService;
use App\Support\StockOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le etichette da stampare: quelle di un carico confermato, già contate, o
 * quelle di articoli scelti a mano.
 */
class LabelController extends Controller
{
    public function create(Request $request, StockOverview $overview): Response|RedirectResponse
    {
        $receipt = $request->has('carico')
            ? GoodsReceipt::query()->where('status', ReceiptStatus::Confirmed)->findOrFail($request->integer('carico'))
            : null;

        // Se una variante è arrivata a due costi ha due righe: i pezzi si sommano.
        $pieces = $receipt?->lines()->selectRaw('variant_id, sum(qty) as pieces')->groupBy('variant_id')->pluck('pieces', 'variant_id')
            ->map(fn (mixed $qty) => (int) $qty)->all() ?? [];

        return Inertia::render('labels/form', [
            'receipt_id' => $receipt?->id,
            'products' => $overview->products(
                Product::query()
                    ->whereHas('variants', fn ($variants) => $variants->whereKey(array_keys($pieces)))
                    ->orderBy('name')
                    ->orderBy('id')
                    ->get(),
                array_keys($pieces),
            ),
            'quantities' => array_map(
                fn (int $id, int $qty) => ['variant_id' => $id, 'qty' => $qty],
                array_keys($pieces),
                $pieces,
            ),
            'printers' => Printer::query()
                ->usable(PrinterType::Labels)
                ->orderBy('id')
                ->get(['id', 'name', 'paper_width_mm', 'paper_height_mm']),
        ]);
    }

    public function store(LabelsRequest $request, PrintService $prints): RedirectResponse
    {
        $job = $prints->printLabels($request->printer(), $request->quantities(), $request->user(), $request->receipt(), $request->boolean('promotion_prices'));

        Inertia::flash('toast', $job->status === PrintStatus::Failed
            ? ['type' => 'error', 'message' => 'Etichette non stampate: '.$job->error]
            : ['type' => 'success', 'message' => 'Etichette mandate in stampa.']);

        return to_route('prints.index');
    }
}
