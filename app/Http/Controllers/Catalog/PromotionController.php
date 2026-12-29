<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\Permission;
use App\Enums\PromotionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\PromotionRequest;
use App\Models\Product;
use App\Models\Promotion;
use App\Rules\ShopTime;
use App\Services\PromotionService;
use App\Support\CategoryTree;
use App\Support\PageLinks;
use App\Support\PromotionPreview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le promozioni: elenco, modulo, anteprima e fine anticipata.
 */
class PromotionController extends Controller
{
    private const PER_PAGE = 25;

    private const PER_LIST = 20;

    public function __construct(private PromotionService $promotions) {}

    public function index(): Response
    {
        $tree = new CategoryTree;
        $row = fn (Promotion $promotion) => $this->row($promotion, $tree);
        $now = now();
        $open = Promotion::query()
            ->with('items.product')
            ->where(fn (Builder $query) => $query->where('active', false)->orWhere('ends_at', '>', $now))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Promotion $promotion) => $promotion->status($now)->value);
        $ended = Promotion::query()
            ->with('items.product')
            ->where('active', true)
            ->where('ends_at', '<=', $now)
            ->orderByDesc('ends_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('promotions/index', [
            'running' => $open->get(PromotionStatus::Running->value)?->map($row)->values() ?? [],
            'planned' => $open->get(PromotionStatus::Planned->value)?->map($row)->values() ?? [],
            'inactive' => $open->get(PromotionStatus::Inactive->value)?->map($row)->values() ?? [],
            'ended' => array_map($row, $ended->items()),
            'pagination' => PageLinks::from($ended),
        ]);
    }

    /**
     * Con `copia` parte dagli stessi articoli e dallo stesso sconto di un'altra,
     * senza le date.
     */
    public function create(Request $request): Response
    {
        $copied = Promotion::query()->with('items.product.brand')->find($request->integer('copia'));

        return Inertia::render('promotions/form', [
            'promotion' => null,
            'copy' => $copied === null ? null : $this->fields($copied),
            ...$this->options(),
        ]);
    }

    public function store(PromotionRequest $request): RedirectResponse
    {
        $promotion = $this->promotions->create($request->draft(), $request->user());

        return $this->saved($promotion);
    }

    public function edit(Promotion $promotion): Response
    {
        $promotion->load(['items.product.brand', 'user']);

        return Inertia::render('promotions/form', [
            'promotion' => [
                'id' => $promotion->id,
                'status' => $promotion->status()->value,
                'discount' => $promotion->discount(),
                'stopped' => $promotion->stopped_at !== null,
                'user' => $promotion->user->name,
                ...$this->fields($promotion),
            ],
            'copy' => null,
            ...$this->options(),
        ]);
    }

    public function update(PromotionRequest $request, Promotion $promotion): RedirectResponse
    {
        return $this->saved($this->promotions->update($promotion, $request->draft(), $request->user()));
    }

    /**
     * L'unica cosa che si può cambiare a promozione cominciata.
     */
    public function moveEnd(Request $request, Promotion $promotion): RedirectResponse
    {
        $data = $request->validate(['ends_at' => ['bail', 'required', new ShopTime]], ['ends_at.required' => 'Scrivi quando finisce.']);
        $end = ShopTime::parse($data['ends_at']);
        assert($end !== null);
        $this->promotions->moveEnd($promotion, $end, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$promotion->name} ora finisce il {$end->format('d/m/Y')} alle {$end->format('H:i')}."]);

        return to_route('promotions.index');
    }

    public function stop(Request $request, Promotion $promotion): RedirectResponse
    {
        $this->promotions->stop($promotion, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$promotion->name} è stata fermata: i prezzi sono già tornati quelli di prima."]);

        return to_route('promotions.index');
    }

    public function destroy(Request $request, Promotion $promotion): RedirectResponse
    {
        $this->promotions->delete($promotion, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$promotion->name} eliminata."]);

        return to_route('promotions.index');
    }

    public function preview(PromotionRequest $request, PromotionPreview $preview): JsonResponse
    {
        return response()->json($preview->of(
            $request->draft(),
            $request->filled('promotion_id') ? $request->integer('promotion_id') : null,
            Gate::allows(Permission::ViewCosts->value),
        ));
    }

    /**
     * I prodotti da scegliere, venti alla volta.
     */
    public function products(Request $request): JsonResponse
    {
        $products = Product::query()
            ->with('brand')
            ->where('active', true)
            ->lookup($request->string('cerca')->trim()->limit(100, '')->toString())
            ->orderBy('name')
            ->orderBy('id')
            ->simplePaginate(self::PER_LIST, pageName: 'pagina');

        return response()->json([
            'products' => array_map($this->product(...), $products->items()),
            'more' => $products->hasMorePages(),
        ]);
    }

    private function saved(Promotion $promotion): RedirectResponse
    {
        $start = "il {$promotion->starts_at->format('d/m/Y')} alle {$promotion->starts_at->format('H:i')}";

        Inertia::flash('toast', ['type' => 'success', 'message' => match ($promotion->status()) {
            PromotionStatus::Inactive => "{$promotion->name} salvata, ma non è attiva: non comincerà.",
            PromotionStatus::Planned => "{$promotion->name} salvata: comincia da sola {$start}.",
            default => "{$promotion->name} è cominciata: i prezzi sono già scontati.",
        }]);

        return to_route('promotions.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Promotion $promotion, CategoryTree $tree): array
    {
        $categories = $promotion->items->pluck('category_id')->filter()->map(fn (int $id) => $tree->path($id));
        $products = $promotion->items->pluck('product')->filter()->map(fn (Product $product) => $product->name);

        return [
            'id' => $promotion->id,
            'name' => $promotion->name,
            'status' => $promotion->status()->value,
            'discount' => $promotion->discount(),
            'starts_at' => $promotion->starts_at->toIso8601String(),
            'ends_at' => $promotion->ends_at->toIso8601String(),
            'stopped' => $promotion->stopped_at !== null,
            'items' => [...$categories->sort()->values(), ...$products->sort()->values()],
        ];
    }

    /**
     * I valori dei campi del modulo.
     *
     * @return array<string, mixed>
     */
    private function fields(Promotion $promotion): array
    {
        return [
            'name' => $promotion->name,
            'type' => $promotion->type->value,
            'value' => $promotion->value,
            'starts_at' => $promotion->starts_at->format(ShopTime::FORMAT),
            'ends_at' => $promotion->ends_at->format(ShopTime::FORMAT),
            'active' => $promotion->active,
            'products' => $promotion->items->pluck('product')->filter()->sortBy('name')->map($this->product(...))->values(),
            'category_ids' => $promotion->items->pluck('category_id')->filter()->values(),
        ];
    }

    /**
     * @return array{id: int, name: string, brand: string, base_price_cents: int}
     */
    private function product(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'brand' => $product->brand->name,
            'base_price_cents' => $product->base_price_cents,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'categories' => (new CategoryTree)->options(),
        ];
    }
}
