<?php

namespace App\Http\Controllers\Ratings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ratings\CriteriaRequest;
use App\Models\Category;
use App\Models\ProductRating;
use App\Models\RatingCriterion;
use App\Services\RatingService;
use App\Support\CriteriaTree;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * I criteri di rating di una categoria.
 */
class CriteriaController extends Controller
{
    /** Solo una proposta per cominciare: si cambiano prima di salvare. */
    private const PROPOSALS = [
        ['name' => 'Scarpe', 'criteria' => ['Materiali', 'Suola', 'Ammortizzazione', 'Comfort', 'Durata']],
        ['name' => 'Vestiti', 'criteria' => ['Tessuto', 'Cuciture', 'Vestibilità', 'Tenuta ai lavaggi']],
    ];

    public function edit(Category $category): Response
    {
        $tree = new CriteriaTree;
        $path = fn (int $id) => ['id' => $id, 'path' => $tree->categories->path($id)];
        $owner = $tree->ownerOf($category->id);
        // Quelli che varrebbero se questa categoria non ne avesse di suoi.
        $above = $category->parent_id === null ? null : $tree->ownerOf($category->parent_id);
        $ancestors = $tree->categories->withAncestors($category->id);
        $top = end($ancestors);
        // Tutto ciò che sta sotto e non incontra prima criteri più vicini.
        $followers = array_filter(
            $tree->categories->withDescendants($category->id),
            fn (int $id) => $tree->ownerOf($id) === $owner,
        );

        return Inertia::render('categories/criteria', [
            'category' => $path($category->id),
            'criteria' => RatingCriterion::query()
                ->where('category_id', $category->id)
                ->withCount('ratings')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (RatingCriterion $criterion) => [
                    'id' => $criterion->id,
                    'name' => $criterion->name,
                    'active' => $criterion->active,
                    'votes' => $criterion->ratings_count,
                ]),
            'inherited' => $above === null ? null : [
                ...$path($above),
                'criteria' => $tree->of($above)->pluck('name'),
                // Con dei criteri suoi, i voti già dati con questi non conterebbero più.
                'voted_products' => $owner !== $above ? 0 : ProductRating::query()
                    ->join('products', 'products.id', '=', 'product_ratings.product_id')
                    ->whereIn('products.category_id', $followers)
                    ->whereIn('product_ratings.rating_criterion_id', $tree->of($above)->modelKeys())
                    ->distinct()
                    ->count('product_ratings.product_id'),
            ],
            'followers' => array_values(array_map(
                $tree->categories->path(...),
                array_diff($followers, [$category->id]),
            )),
            // Con i criteri qui, valgono per tutto il ramo.
            'top' => $top === $category->id ? null : $path((int) $top),
            'proposals' => self::PROPOSALS,
        ]);
    }

    public function update(CriteriaRequest $request, Category $category, RatingService $ratings): RedirectResponse
    {
        $ratings->saveCriteria($category, $request->criteria(), $request->known());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Criteri di {$category->name} salvati."]);

        return to_route('categories.criteria.edit', $category);
    }
}
