<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CategoryRequest;
use App\Models\Category;
use App\Models\SizeSystem;
use App\Support\CategoryTree;
use Illuminate\Http\RedirectResponse;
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
            'category' => $category->only('id', 'name', 'parent_id', 'size_system_id'),
            ...$this->formOptions($category),
        ]);
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Categoria {$category->name} aggiornata."]);

        return to_route('categories.index');
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->products()->exists() || $category->children()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => "La categoria {$category->name} contiene prodotti o sottocategorie e non si può eliminare."]);

            return back();
        }

        $category->delete();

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
