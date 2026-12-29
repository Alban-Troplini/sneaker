<?php

namespace App\Support;

use App\Enums\ReturnReason;
use App\Models\Product;
use App\Models\ProductRating;
use App\Models\ReturnLine;
use App\Models\SaleLine;
use Illuminate\Database\Eloquent\Builder;

/**
 * Unico punto che calcola medie e resi per difetto. Li vede solo chi ha
 * `ratings.manage`.
 *
 * Ogni elenco costa sempre le stesse due query, quanti che siano i prodotti.
 */
class RatingStats
{
    public function __construct(public readonly CriteriaTree $criteria) {}

    /**
     * @param  iterable<Product>  $products
     * @return array<int, RatingScore> per id del prodotto
     */
    public function scores(iterable $products): array
    {
        $products = [...$products];
        $rows = $this->scoreQuery()
            ->whereIn('product_ratings.product_id', self::ids($products))
            ->toBase()
            ->get()
            ->keyBy('product_id');
        $scores = [];

        foreach ($products as $product) {
            $row = $rows->get($product->id);
            $scores[$product->id] = new RatingScore(
                (int) ($row->total ?? 0),
                (int) ($row->votes ?? 0),
                $this->criteria->of($product->category_id)->count(),
            );
        }

        return $scores;
    }

    /**
     * @param  iterable<Product>  $products
     * @return array<int, DefectRate> per id del prodotto
     */
    public function defects(iterable $products): array
    {
        $ids = self::ids([...$products]);
        $rows = $this->defectQuery($ids)->toBase()->get()->keyBy('product_id');
        $rates = [];

        foreach ($ids as $id) {
            $row = $rows->get($id);
            $rates[$id] = new DefectRate((int) ($row->sold ?? 0), (int) ($row->defective ?? 0));
        }

        return $rates;
    }

    /**
     * Per ogni prodotto votato `votes` e `total`, contando solo i voti sui criteri
     * attivi che valgono adesso per la sua categoria.
     *
     * @return Builder<ProductRating>
     */
    public function scoreQuery(): Builder
    {
        $groups = $this->criteria->groups();

        return ProductRating::query()
            ->join('products', 'products.id', '=', 'product_ratings.product_id')
            ->join('rating_criteria', 'rating_criteria.id', '=', 'product_ratings.rating_criterion_id')
            ->where('rating_criteria.active', true)
            ->when($groups === [], fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->where(function (Builder $query) use ($groups): void {
                foreach ($groups as $owner => $categories) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('rating_criteria.category_id', $owner)
                        ->whereIn('products.category_id', $categories));
                }
            })
            ->groupBy('product_ratings.product_id')
            ->select('product_ratings.product_id')
            ->selectRaw('count(*) as votes, sum(product_ratings.score) as total');
    }

    /**
     * Per ogni prodotto venduto `sold` e `defective`, da sempre: la garanzia dura
     * due anni e un difetto può tornare molto dopo la vendita. Con un periodo più
     * corto si conterebbero resi di vendite rimaste fuori.
     *
     * Conta il motivo del reso, non com'è il pezzo. La nuova vendita di un cambio
     * è una vendita come le altre.
     *
     * @param  list<int>|null  $productIds  tutti, se manca
     * @return Builder<SaleLine>
     */
    public function defectQuery(?array $productIds = null): Builder
    {
        $returned = ReturnLine::query()
            ->join('sale_lines', 'sale_lines.id', '=', 'return_lines.sale_line_id')
            ->join('variants', 'variants.id', '=', 'sale_lines.variant_id')
            ->where('return_lines.reason', ReturnReason::Defect)
            ->when($productIds !== null, fn (Builder $query) => $query->whereIn('variants.product_id', $productIds ?? []))
            ->groupBy('variants.product_id')
            ->select('variants.product_id')
            ->selectRaw('sum(return_lines.qty) as qty');

        return SaleLine::query()
            ->join('variants', 'variants.id', '=', 'sale_lines.variant_id')
            ->leftJoinSub($returned, 'returned', 'returned.product_id', '=', 'variants.product_id')
            ->when($productIds !== null, fn (Builder $query) => $query->whereIn('variants.product_id', $productIds ?? []))
            ->groupBy('variants.product_id')
            ->select('variants.product_id')
            // Di ogni prodotto il totale dei resi è uno solo: `max` serve solo al raggruppamento.
            ->selectRaw('sum(sale_lines.qty) as sold, coalesce(max(returned.qty), 0) as defective');
    }

    /**
     * @param  array<int, Product>  $products
     * @return list<int>
     */
    private static function ids(array $products): array
    {
        return array_values(array_map(fn (Product $product) => $product->id, $products));
    }
}
