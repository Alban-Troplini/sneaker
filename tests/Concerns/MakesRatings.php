<?php

namespace Tests\Concerns;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductRating;
use App\Models\RatingCriterion;
use App\Models\User;
use App\Services\RatingService;

/**
 * Criteri e voti nei test, scritti con lo stesso servizio delle pagine.
 */
trait MakesRatings
{
    /**
     * Aggiunge dei criteri a quelli che la categoria ha già.
     *
     * @return array<string, RatingCriterion> per nome
     */
    protected function criteria(Category $category, string ...$names): array
    {
        $current = $this->criteriaOf($category);
        app(RatingService::class)->saveCriteria($category, [
            ...array_map(fn (RatingCriterion $row) => ['id' => $row->id, 'name' => $row->name, 'active' => $row->active], array_values($current)),
            ...array_map(fn (string $name) => ['id' => null, 'name' => $name, 'active' => true], array_values($names)),
        ], array_column($current, 'id'));

        return $this->criteriaOf($category);
    }

    protected function switchCriterion(RatingCriterion $criterion, bool $active): void
    {
        $category = Category::query()->findOrFail($criterion->category_id);
        $rows = $this->criteriaOf($category);
        app(RatingService::class)->saveCriteria($category, array_map(fn (RatingCriterion $row) => [
            'id' => $row->id,
            'name' => $row->name,
            'active' => $row->is($criterion) ? $active : $row->active,
        ], array_values($rows)), array_column($rows, 'id'));
    }

    /**
     * @param  array<int, int|null>  $scores  per id del criterio
     */
    protected function rate(Product $product, array $scores, ?User $user = null): void
    {
        $saved = ProductRating::query()->where('product_id', $product->id)->get()->keyBy('rating_criterion_id');
        $votes = [];

        foreach ($scores as $id => $score) {
            $votes[$id] = [
                'score' => $score,
                'note' => null,
                'seen_score' => $saved->get($id)?->score,
                'seen_note' => $saved->get($id)?->note,
            ];
        }

        app(RatingService::class)->saveVotes($product, $votes, $user ?? User::factory()->admin()->create());
    }

    /**
     * @return array<string, RatingCriterion>
     */
    private function criteriaOf(Category $category): array
    {
        return RatingCriterion::query()->where('category_id', $category->id)->orderBy('sort_order')->get()->keyBy('name')->all();
    }
}
