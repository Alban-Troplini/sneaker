<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CategoryRequest;
use App\Models\Category;
use App\Models\PromotionItem;
use App\Models\SizeSystem;
use App\Services\PricingService;
use App\Services\RatingService;
use App\Support\CategoryTree;
use App\Support\LowStock;
use App\Support\PromotionScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(): Response
    {
        $tree = new CategoryTree;

        return Inertia::render('categories/index', [
            'categories' => Category::query()
                ->with('sizeSystem')
                ->withCount('products')
                ->get()
                ->map(fn (Category $category) => [
                    'id' => $category->id,
                    'path' => $tree->path($category->id),
                    'size_system' => $category->sizeSystem->name,
                    'products_count' => $category->products_count,
                    'min_stock' => $tree->minStock($category->id),
                ])
                ->sortBy('path', SORT_NATURAL | SORT_FLAG_CASE)
                ->values(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('categories/form', ['category' => null, ...$this->formOptions()]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $category = Category::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Categoria {$category->name} creata."]);

        return to_route('categories.index');
    }

    public function edit(Category $category): Response
    {
        return Inertia::render('categories/form', [
            'category' => $category->only('id', 'name', 'parent_id', 'size_system_id', 'min_stock'),
            ...$this->formOptions($category),
        ]);
    }

    /**
     * Spostandola in un'altra categoria, per i suoi prodotti possono valere altre promozioni.
     */
    public function update(CategoryRequest $request, Category $category, PricingService $pricing): RedirectResponse
    {
        $category = $pricing->change(function () use ($request, $category, $pricing): Category {
            $current = Category::query()->findOrFail($category->id)->fill($request->validated());
            $moved = $current->isDirty('parent_id');
            $products = $moved ? PromotionScope::products([], [$current->id])->pluck('id')->all() : [];
            $pricing->lock($products);
            $current->save();
            $pricing->syncPromotions($products, $request->user());

            return $current;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Categoria {$category->name} aggiornata."]);

        return to_route('categories.index');
    }

    public function destroy(Category $category, RatingService $ratings): RedirectResponse
    {
        if ($category->products()->exists() || $category->children()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => "La categoria {$category->name} contiene prodotti o sottocategorie e non si può eliminare."]);

            return back();
        }

        if (PromotionItem::query()->where('category_id', $category->id)->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => "La categoria {$category->name} è in una promozione e non si può eliminare."]);

            return back();
        }

        // Con i criteri vanno via solo quelli mai usati: se hanno dei voti la categoria resta.
        DB::transaction(function () use ($category, $ratings): void {
            $ratings->deleteCriteriaOf($category);
            $category->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Categoria {$category->name} eliminata."]);

        return to_route('categories.index');
    }

    /**
     * Una categoria non può finire dentro sé stessa, quindi il suo ramo non si propone.
     *
     * @return array<string, mixed>
     */
    private function formOptions(?Category $category = null): array
    {
        $tree = new CategoryTree;
        $excluded = $category === null ? [] : $tree->withDescendants($category->id);

        return [
            'defaultMinStock' => LowStock::DEFAULT,
            'parents' => array_values(array_filter(
                $tree->options(),
                fn (array $option) => ! in_array($option['id'], $excluded, true),
            )),
            'sizeSystems' => SizeSystem::query()
                ->with('sizes')
                ->orderBy('name')
                ->get()
                ->map(fn (SizeSystem $system) => [
                    'id' => $system->id,
                    'name' => $system->name,
                    'sizes' => $system->sizes->pluck('value'),
                ]),
        ];
    }
}
