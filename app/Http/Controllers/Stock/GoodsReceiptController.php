<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\GoodsReceiptRequest;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Location;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Variant;
use App\Services\GoodsReceiptService;
use App\Support\PageLinks;
use App\Support\ScanCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Carichi di merce: si scrivono in bozza, si rileggono e si confermano.
 */
class GoodsReceiptController extends Controller
{
    private const PER_PAGE = 25;

    private const MAX_RESULTS = 10;

    public function __construct(private GoodsReceiptService $receipts) {}

    public function index(): Response
    {
        $receipts = GoodsReceipt::query()
            ->with(['supplier', 'location'])
            ->withSum('lines as pieces', 'qty')
            ->withSum('lines as total_cents', DB::raw('qty * unit_cost_cents'))
            // "bozza" viene prima di "confermato": in cima resta ciò che è da finire.
            ->orderBy('status')
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('receipts/index', [
            'receipts' => array_map(fn (GoodsReceipt $receipt) => [
                ...$this->summary($receipt),
                'pieces' => (int) $receipt->getAttribute('pieces'),
                'total_cents' => (int) $receipt->getAttribute('total_cents'),
            ], $receipts->items()),
            'pagination' => PageLinks::from($receipts),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('receipts/form', [
            'receipt' => null,
            'products' => [],
            ...$this->options(),
        ]);
    }

    public function store(GoodsReceiptRequest $request): RedirectResponse
    {
        $receipt = $this->receipts->saveDraft(null, $request->receiptAttributes(), $request->lines(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bozza salvata. Controllala e conferma il carico.']);

        return to_route('receipts.show', $receipt);
    }

    /**
     * Il riepilogo: per una bozza è il controllo prima della conferma.
     */
    public function show(GoodsReceipt $receipt): Response
    {
        return Inertia::render('receipts/show', [
            'receipt' => [
                ...$this->summary($receipt),
                'user' => $receipt->user->name,
                'confirmed_at' => $receipt->isConfirmed() ? $receipt->updated_at->toIso8601String() : null,
            ],
            // Una riga per modello, colore e costo, con dentro le taglie.
            'rows' => $this->lines($receipt)
                ->groupBy(fn (GoodsReceiptLine $line) => implode('-', [
                    $line->variant->product_id, $line->unit_cost_cents, $line->variant->color,
                ]))
                ->map(function (Collection $lines): array {
                    $line = $lines->firstOrFail();

                    return [
                        'id' => $line->id,
                        'product_id' => $line->variant->product_id,
                        'name' => $line->variant->product->name,
                        'brand' => $line->variant->product->brand->name,
                        'color' => $line->variant->color,
                        'sizes' => $lines->map(fn (GoodsReceiptLine $line) => [
                            'size' => $line->variant->size->value,
                            'qty' => $line->qty,
                        ])->values(),
                        'unit_cost_cents' => $line->unit_cost_cents,
                    ];
                })
                ->values(),
        ]);
    }

    public function edit(GoodsReceipt $receipt): Response|RedirectResponse
    {
        if ($receipt->isConfirmed()) {
            return to_route('receipts.show', $receipt);
        }

        $lines = $this->lines($receipt);

        return Inertia::render('receipts/form', [
            'receipt' => [
                'id' => $receipt->id,
                'supplier_id' => $receipt->supplier_id,
                'location_id' => $receipt->location_id,
                'document_no' => $receipt->document_no,
                'received_at' => $receipt->received_at->toDateString(),
                'items' => $lines
                    ->groupBy(fn (GoodsReceiptLine $line) => "{$line->variant->product_id}-{$line->unit_cost_cents}")
                    ->map(fn (Collection $lines) => [
                        'product_id' => $lines->firstOrFail()->variant->product_id,
                        'unit_cost_cents' => $lines->firstOrFail()->unit_cost_cents,
                        'quantities' => $lines
                            ->groupBy('variant_id')
                            ->map(fn (Collection $same, int $id) => ['variant_id' => $id, 'qty' => $same->sum('qty')])
                            ->values(),
                    ])
                    ->values(),
            ],
            'products' => $this->presentProducts(
                Product::query()->whereKey($lines->pluck('variant.product_id')->unique()),
                $lines->pluck('variant_id')->all(),
            ),
            ...$this->options($receipt),
        ]);
    }

    public function update(GoodsReceiptRequest $request, GoodsReceipt $receipt): RedirectResponse
    {
        $this->receipts->saveDraft($receipt, $request->receiptAttributes(), $request->lines(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bozza salvata. Controllala e conferma il carico.']);

        return to_route('receipts.show', $receipt);
    }

    public function destroy(GoodsReceipt $receipt): RedirectResponse
    {
        $this->receipts->deleteDraft($receipt);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bozza eliminata.']);

        return to_route('receipts.index');
    }

    public function confirm(Request $request, GoodsReceipt $receipt): RedirectResponse
    {
        $this->receipts->confirm($receipt, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Carico confermato: giacenze e costi sono aggiornati.']);

        return to_route('receipts.show', $receipt);
    }

    /**
     * Ricerca degli articoli da aggiungere, per nome, marca o codice.
     */
    public function products(Request $request): JsonResponse
    {
        $text = $request->string('cerca')->trim()->limit(100, '')->toString();
        $code = ScanCode::normalize($text);

        $query = Product::query()
            ->where('active', true)
            ->whereHas('variants', fn (Builder $variants) => $variants->where('active', true))
            // Un numero può essere un codice ma anche un nome, come "574".
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->search($text))
                ->when($code, fn (Builder $query, string $code) => $query
                    ->orWhereHas('variants', fn (Builder $variants) => $variants->where('qr_code', $code))))
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::MAX_RESULTS);

        return response()->json(['products' => $text === '' ? [] : $this->presentProducts($query)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(GoodsReceipt $receipt): array
    {
        return [
            'id' => $receipt->id,
            'supplier' => $receipt->supplier->name,
            'location' => $receipt->location->name,
            'document_no' => $receipt->document_no,
            'received_at' => $receipt->received_at->toDateString(),
            'confirmed' => $receipt->isConfirmed(),
        ];
    }

    /**
     * Nell'ordine in cui sono state scritte.
     *
     * @return Collection<int, GoodsReceiptLine>
     */
    private function lines(GoodsReceipt $receipt): Collection
    {
        return $receipt->lines()->with(['variant.size', 'variant.product.brand'])->orderBy('id')->get()->toBase();
    }

    /**
     * Le varianti attive di ogni modello, più quelle già nella bozza, e
     * l'ultimo costo di ogni fornitore.
     *
     * @param  Builder<Product>  $query
     * @param  array<int, int>  $variantIds
     * @return list<array<string, mixed>>
     */
    private function presentProducts(Builder $query, array $variantIds = []): array
    {
        return array_values($query->with(['brand', 'variants.size', 'suppliers'])->get()->map(fn (Product $product) => [
            'id' => $product->id,
            'name' => $product->name,
            'brand' => $product->brand->name,
            'variants' => $product->variants
                ->filter(fn (Variant $variant) => $variant->active || in_array($variant->id, $variantIds, true))
                ->sortBy([['color', 'asc'], ['size.sort_order', 'asc']])
                ->map(fn (Variant $variant) => [
                    'id' => $variant->id,
                    'color' => $variant->color,
                    'size' => $variant->size->value,
                ])
                ->values(),
            'last_costs' => $product->suppliers
                ->whereNotNull('pivot.last_cost_cents')
                ->map(fn (Supplier $supplier) => [
                    'supplier_id' => $supplier->id,
                    'cents' => $supplier->pivot->last_cost_cents,
                ])
                ->values(),
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function options(?GoodsReceipt $receipt = null): array
    {
        return [
            'suppliers' => Supplier::query()
                ->where('active', true)
                ->when($receipt, fn (Builder $query, GoodsReceipt $receipt) => $query->orWhere('id', $receipt->supplier_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'locations' => Location::query()->receivable()->orderBy('id')->get(['id', 'name']),
            'today' => today()->toDateString(),
        ];
    }
}
