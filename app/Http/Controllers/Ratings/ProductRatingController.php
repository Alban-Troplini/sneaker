<?php

namespace App\Http\Controllers\Ratings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ratings\VotesRequest;
use App\Models\Product;
use App\Models\ProductRating;
use App\Models\RatingCriterion;
use App\Services\RatingService;
use App\Support\RatingStats;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * I voti di un modello, un criterio alla volta.
 */
class ProductRatingController extends Controller
{
    public function edit(Product $product, RatingStats $stats): Response
    {
        $tree = $stats->criteria;
        $owner = $tree->ownerOf($product->category_id);
        $criteria = $tree->of($product->category_id);
        $ratings = $product->ratings()->with(['user', 'criterion'])->get()->keyBy('rating_criterion_id');
        $others = $ratings->reject(fn (ProductRating $rating) => $criteria->contains('id', $rating->rating_criterion_id));

        return Inertia::render('products/ratings', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
                'category' => $tree->categories->path($product->category_id),
                'category_id' => $product->category_id,
            ],
            'score' => $stats->scores([$product])[$product->id]->toArray(),
            'defects' => $stats->defects([$product])[$product->id]->toArray(),
            'criteria_from' => $owner === null ? null : $tree->categories->path($owner),
            'criteria' => $criteria->map(fn (RatingCriterion $criterion) => [
                'id' => $criterion->id,
                'name' => $criterion->name,
                'rating' => $this->rating($ratings->get($criterion->id)),
            ])->values(),
            // Salvati, ma adesso fuori dalla media.
            'others' => $others->map(fn (ProductRating $rating) => [
                'id' => $rating->id,
                'name' => $rating->criterion->name,
                'category' => $tree->categories->path($rating->criterion->category_id),
                'active' => $rating->criterion->active,
                ...(array) $this->rating($rating),
            ])->values(),
        ]);
    }

    public function update(VotesRequest $request, Product $product, RatingService $ratings): RedirectResponse
    {
        $ratings->saveVotes($product, $request->votes(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Voti di {$product->name} salvati."]);

        return to_route('products.ratings.edit', $product);
    }

    /**
     * @return array{score: int, note: string|null, user: string, updated_at: string}|null
     */
    private function rating(?ProductRating $rating): ?array
    {
        return $rating === null ? null : [
            'score' => $rating->score,
            'note' => $rating->note,
            'user' => $rating->user->name,
            'updated_at' => $rating->updated_at->toIso8601String(),
        ];
    }
}
