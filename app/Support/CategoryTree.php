<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;

/**
 * Le categorie con il percorso completo, per esempio "Scarpe / Running".
 * Sono poche decine: si leggono tutte insieme.
 */
class CategoryTree
{
    /** @var Collection<int, Category> */
    private Collection $categories;

    public function __construct()
    {
        $this->categories = Category::query()->get()->keyBy('id');
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_values($this->categories->modelKeys());
    }

    public function has(int $id): bool
    {
        return $this->categories->has($id);
    }

    public function name(int $id): string
    {
        return $this->categories->get($id)->name ?? '';
    }

    public function path(int $id): string
    {
        $names = [];

        for ($category = $this->categories->get($id); $category !== null; $category = $this->parentOf($category)) {
            array_unshift($names, $category->name);
        }

        return implode(' / ', $names);
    }

    /**
     * La categoria stessa e tutte quelle che contiene.
     *
     * @return list<int>
     */
    public function withDescendants(int $id): array
    {
        $ids = [$id];

        foreach ($this->categories->where('parent_id', $id) as $child) {
            array_push($ids, ...$this->withDescendants($child->id));
        }

        return $ids;
    }

    /**
     * La categoria stessa e tutte quelle che la contengono.
     *
     * @return list<int>
     */
    public function withAncestors(int $id): array
    {
        $ids = [];

        for ($category = $this->categories->get($id); $category !== null; $category = $this->parentOf($category)) {
            $ids[] = $category->id;
        }

        return $ids;
    }

    /**
     * La soglia di sotto scorta che vale per una categoria: la sua o, se è vuota,
     * quella della prima categoria di sopra che ne ha una.
     */
    public function minStock(int $id): ?int
    {
        foreach ($this->withAncestors($id) as $category) {
            $own = $this->categories->get($category)?->min_stock;

            if ($own !== null) {
                return $own;
            }
        }

        return null;
    }

    /**
     * Scelte per i menu a tendina, in ordine di percorso.
     *
     * @return list<array{id: int, path: string, size_system_id: int, min_stock: int|null}>
     */
    public function options(): array
    {
        return array_values($this->categories
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'path' => $this->path($category->id),
                'size_system_id' => $category->size_system_id,
                'min_stock' => $this->minStock($category->id),
            ])
            ->sortBy('path', SORT_NATURAL | SORT_FLAG_CASE)
            ->all());
    }

    private function parentOf(Category $category): ?Category
    {
        return $category->parent_id === null ? null : $this->categories->get($category->parent_id);
    }
}
