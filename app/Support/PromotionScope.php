<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Promotion;
use App\Models\PromotionItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Quali promozioni valgono per quali prodotti. Una categoria comprende le sue
 * sottocategorie, così come sono adesso.
 */
class PromotionScope
{
    /** @var Collection<int, Promotion> attive e non ancora finite */
    private Collection $promotions;

    private CategoryTree $tree;

    public function __construct(CarbonInterface $now)
    {
        $this->tree = new CategoryTree;
        $this->promotions = Promotion::query()
            ->with('items')
            ->where('active', true)
            // Un giorno di margine: nel database l'ora ripetuta di ottobre non si distingue.
            ->where('ends_at', '>', $now->copy()->subDay())
            ->orderBy('id')
            ->get()
            ->filter(fn (Promotion $promotion) => $promotion->ends_at->gt($now))
            ->values();
    }

    /**
     * @return list<Promotion>
     */
    public function of(Product $product): array
    {
        $categories = $this->tree->withAncestors($product->category_id);

        return array_values($this->promotions
            ->filter(fn (Promotion $promotion) => $promotion->items->contains(
                fn (PromotionItem $item) => $item->product_id === $product->id
                    || ($item->category_id !== null && in_array($item->category_id, $categories, true)),
            ))
            ->all());
    }

    /**
     * I prodotti scelti a uno a uno e quelli delle categorie.
     *
     * @param  array<int, int>  $productIds
     * @param  array<int, int>  $categoryIds
     * @return Builder<Product>
     */
    public static function products(array $productIds, array $categoryIds): Builder
    {
        $tree = new CategoryTree;
        $categories = array_merge([], ...array_map($tree->withDescendants(...), array_values($categoryIds)));

        return Product::query()->where(fn (Builder $query) => $query
            ->whereKey($productIds)
            ->orWhereIn('category_id', $categories));
    }
}
