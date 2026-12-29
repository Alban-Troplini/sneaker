<?php

namespace App\Http\Controllers\Ratings;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\DefectRate;
use App\Support\PageLinks;
use App\Support\RatingComparison;
use App\Support\RatingStats;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * L'elenco dei prodotti con media e resi per difetto, e il confronto.
 */
class RatingController extends Controller
{
    private const PER_PAGE = 25;

    private const BY_AVERAGE = 'media';

    private const BY_DEFECTS = 'difetti';

    public function index(Request $request, RatingStats $stats): Response
    {
        $categories = $stats->criteria->categories;
        $search = $request->string('cerca')->trim()->limit(100, '')->toString();
        $categoryId = $request->integer('categoria') ?: null;
        $order = $request->input('ordine') === self::BY_DEFECTS ? self::BY_DEFECTS : self::BY_AVERAGE;
        $unrated = $request->boolean('non_votati');

        $query = Product::query()
            ->select('products.*')
            ->leftJoinSub($stats->scoreQuery(), 'scores', 'scores.product_id', '=', 'products.id')
            ->search($search)
            ->when($categoryId, fn (Builder $query, int $id) => $query->whereIn('category_id', $categories->withDescendants($id)));
        $unratedCount = $query->clone()->whereNull('scores.votes')->count();

        $products = $query
            ->with('brand')
            ->when($unrated, fn (Builder $query) => $query->whereNull('scores.votes'))
            ->when($order === self::BY_DEFECTS, fn (Builder $query) => $query
                ->leftJoinSub($stats->defectQuery(), 'defects', 'defects.product_id', '=', 'products.id')
                // Prima i dati affidabili: un pezzo reso su uno venduto non è il difetto più grave del negozio.
                ->orderByRaw('case when defects.sold >= ? then 0 when defects.sold > 0 then 1 else 2 end', [DefectRate::RELIABLE_FROM])
                ->orderByRaw('defects.defective * 1.0 / defects.sold desc')
                ->orderByDesc('defects.sold'))
            // Chi non ha voti sta in fondo.
            ->when($order === self::BY_AVERAGE, fn (Builder $query) => $query
                ->orderByRaw('case when scores.votes is null then 1 else 0 end')
                ->orderByRaw('scores.total * 1.0 / scores.votes desc')
                ->orderByDesc('scores.votes'))
            ->orderByDesc('products.active')
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $chosen = Product::query()->whereKey($this->ids($request, 'scelti'))->limit(RatingComparison::MAX)->orderBy('id')->get();
        $scores = $stats->scores($products->items());
        $defects = $stats->defects($products->items());

        return Inertia::render('ratings/index', [
            'products' => array_map(fn (Product $product) => [
                ...$this->choice($product, $stats),
                'brand' => $product->brand->name,
                'category' => $categories->path($product->category_id),
                'category_id' => $product->category_id,
                'active' => $product->active,
                'photo_url' => $product->photoUrl(),
                'score' => $scores[$product->id]->toArray(),
                'defects' => $defects[$product->id]->toArray(),
            ], $products->items()),
            'pagination' => PageLinks::from($products),
            'unrated_count' => $unratedCount,
            'filters' => ['cerca' => $search, 'categoria' => $categoryId, 'ordine' => $order, 'non_votati' => $unrated],
            'categories' => $categories->options(),
            'chosen' => $chosen->map(fn (Product $product) => $this->choice($product, $stats)),
            'reliable_from' => DefectRate::RELIABLE_FROM,
        ]);
    }

    /**
     * I prodotti stanno nell'indirizzo: `?prodotti=12,34`. Così si può riaprire.
     */
    public function compare(Request $request, RatingComparison $comparison): Response
    {
        $ids = $this->ids($request, 'prodotti');

        return Inertia::render('ratings/compare', [
            ...$comparison->of($ids, Gate::allows(Permission::ViewCosts->value)),
            'chosen' => implode(',', array_slice($ids, 0, RatingComparison::MAX)),
            'reliable_from' => DefectRate::RELIABLE_FROM,
        ]);
    }

    /**
     * Ciò che serve per scegliere un prodotto da confrontare.
     *
     * @return array{id: int, name: string, criteria_from: array{id: int, path: string}|null}
     */
    private function choice(Product $product, RatingStats $stats): array
    {
        $owner = $stats->criteria->ownerOf($product->category_id);

        return [
            'id' => $product->id,
            'name' => $product->name,
            'criteria_from' => $owner === null ? null : ['id' => $owner, 'path' => $stats->criteria->categories->path($owner)],
        ];
    }

    /**
     * @return list<int>
     */
    private function ids(Request $request, string $key): array
    {
        $ids = array_map(intval(...), explode(',', $request->string($key)->limit(200, '')->toString()));

        return array_values(array_unique(array_filter($ids, fn (int $id) => $id > 0)));
    }
}
