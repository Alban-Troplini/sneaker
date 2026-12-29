<?php

namespace App\Support;

use App\Models\Product;
use App\Models\RatingCriterion;
use App\Models\Variant;
use App\Services\PricingService;
use Illuminate\Database\Eloquent\Collection;

/**
 * Da 2 a 4 prodotti affiancati, solo se si valutano con gli stessi criteri.
 */
class RatingComparison
{
    public const MIN = 2;

    public const MAX = 4;

    public function __construct(private RatingStats $stats, private PricingService $pricing) {}

    /**
     * @param  list<int>  $ids  nell'ordine in cui mostrarli
     * @param  bool  $withCosts  solo per chi ha `costs.view`: senza, costi e margini non ci sono proprio
     * @return array{problem: string|null, products: list<array<string, mixed>>, criteria: list<array<string, mixed>>, best_average: list<int>}
     */
    public function of(array $ids, bool $withCosts): array
    {
        $products = Product::query()
            ->with('brand')
            ->whereKey(array_slice($ids, 0, self::MAX + 1))
            ->get()
            ->sortBy(fn (Product $product) => array_search($product->id, $ids, true))
            ->values();
        $problem = $this->problem($products);

        if ($problem !== null) {
            return ['problem' => $problem, 'products' => [], 'criteria' => [], 'best_average' => []];
        }

        $products->load(['ratings', 'variants' => fn ($variants) => $variants->withSum('stockLevels as stock', 'qty')]);
        $products->each(fn (Product $product) => $product->variants->each->setRelation('product', $product));
        $scores = $this->stats->scores($products);
        $defects = $this->stats->defects($products);
        $productQuotes = $this->pricing->productQuotes($products);
        $quotes = $this->pricing->quotes($products->flatMap(fn (Product $product) => $product->variants));
        $criteria = $this->stats->criteria->of($products->firstOrFail()->category_id);

        return [
            'problem' => null,
            'products' => array_values($products->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
                'category' => $this->stats->criteria->categories->path($product->category_id),
                'active' => $product->active,
                'photo_url' => $product->photoUrl(),
                'price' => $this->price($this->inUse($product), $quotes, $productQuotes[$product->id]),
                'score' => $scores[$product->id]->toArray(),
                'defects' => $defects[$product->id]->toArray(),
                ...($withCosts ? ['margin' => ProductMargin::of($this->inUse($product), $quotes, $product->vat_rate)->toArray()] : []),
            ])->all()),
            'criteria' => array_values($criteria->map(function (RatingCriterion $criterion) use ($products): array {
                $votes = $products->mapWithKeys(fn (Product $product) => [
                    $product->id => $product->ratings->firstWhere('rating_criterion_id', $criterion->id)?->score,
                ])->all();

                return [
                    'id' => $criterion->id,
                    'name' => $criterion->name,
                    'scores' => $votes,
                    'best' => self::best($votes),
                ];
            })->all()),
            'best_average' => self::best(array_map(fn (RatingScore $score) => $score->tenths(), $scores)),
        ];
    }

    /**
     * Perché questi prodotti non si possono confrontare.
     *
     * @param  Collection<int, Product>  $products
     */
    private function problem(Collection $products): ?string
    {
        if ($products->count() > self::MAX) {
            return 'Si confrontano al massimo '.self::MAX.' prodotti insieme.';
        }

        if ($products->count() < self::MIN) {
            return 'Scegli almeno '.self::MIN.' prodotti da mettere a confronto.';
        }

        $tree = $this->stats->criteria;
        $owners = $products->map(fn (Product $product) => $tree->ownerOf($product->category_id));
        $without = $products->filter(fn (Product $product, int $index) => $owners[$index] === null);

        if ($without->isNotEmpty()) {
            return 'Senza criteri di rating nella categoria non c\'è niente da confrontare: '.$without->implode('name', ', ').'.';
        }

        if ($owners->unique()->count() === 1) {
            return null;
        }

        return 'Questi prodotti si valutano con criteri diversi, quindi i voti non dicono la stessa cosa: '
            .$products->map(fn (Product $product, int $index) => "{$product->name} con quelli di {$tree->categories->path((int) $owners[$index])}")->implode(', ')
            .'. Scegli prodotti che usano gli stessi criteri.';
    }

    /**
     * Le varianti in vendita; se il modello è disattivato, tutte.
     *
     * @return array<int, Variant>
     */
    private function inUse(Product $product): array
    {
        $active = $product->variants->where('active', true);

        return ($active->isEmpty() ? $product->variants : $active)->values()->all();
    }

    /**
     * Il prezzo di adesso. Se le taglie hanno prezzi diversi, dal più basso al più alto.
     *
     * @param  array<int, Variant>  $variants
     * @param  array<int, PriceQuote>  $quotes
     * @return array<string, mixed>
     */
    private function price(array $variants, array $quotes, PriceQuote $model): array
    {
        $prices = array_map(fn (Variant $variant) => $quotes[$variant->id], $variants) ?: [$model];
        usort($prices, fn (PriceQuote $a, PriceQuote $b) => $a->cents <=> $b->cents);
        $highest = end($prices)->cents;

        return [...$prices[0]->toArray(), 'up_to_cents' => $highest > $prices[0]->cents ? $highest : null];
    }

    /**
     * I prodotti con il valore più alto della riga, anche più di uno a pari merito.
     * Nessuno se i voti sono tutti uguali o ce n'è uno solo: non c'è niente da
     * mettere in evidenza.
     *
     * @param  array<int, int|null>  $values  per id del prodotto
     * @return list<int>
     */
    private static function best(array $values): array
    {
        $values = array_filter($values, fn (?int $value) => $value !== null);

        return $values === [] || min($values) === max($values) ? [] : array_keys($values, max($values), true);
    }
}
