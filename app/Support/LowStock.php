<?php

namespace App\Support;

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\Variant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Le taglie sotto scorta: in negozio ce ne sono meno della soglia. La soglia è
 * quella del prodotto o, se è vuota, della sua categoria o della prima di sopra
 * che ne ha una. Vuota ovunque, o zero, vuol dire nessun avviso.
 *
 * Contano solo gli articoli attivi che hanno avuto almeno un movimento: una
 * taglia creata e mai arrivata non è finita.
 */
class LowStock
{
    /** La soglia proposta per una nuova categoria principale. */
    public const DEFAULT = 2;

    /** @var literal-string */
    private string $threshold;

    /** @var list<int> */
    private array $bindings = [];

    public function __construct(CategoryTree $categories)
    {
        $cases = 0;

        foreach ($categories->ids() as $id) {
            $minimum = $categories->minStock($id);

            if ($minimum !== null) {
                array_push($this->bindings, $id, $minimum);
                $cases++;
            }
        }

        $this->threshold = $cases === 0
            ? 'products.min_stock'
            : 'coalesce(products.min_stock, case products.category_id '.str_repeat('when ? then ? ', $cases).'end)';
    }

    /**
     * Con `shop_qty`, `warehouse_qty` e `threshold`.
     *
     * @return Builder<Variant>
     */
    public function query(): Builder
    {
        return $this->watched()
            ->leftJoin('stock_levels as shop', fn ($join) => $join
                ->on('shop.variant_id', '=', 'variants.id')
                ->where('shop.location_id', Location::ofType(LocationType::Shop)->id))
            ->leftJoin('stock_levels as warehouse', fn ($join) => $join
                ->on('warehouse.variant_id', '=', 'variants.id')
                ->where('warehouse.location_id', Location::ofType(LocationType::Warehouse)->id))
            ->whereHas('stockLevels')
            ->whereRaw("coalesce(shop.qty, 0) < {$this->threshold}", $this->bindings)
            ->select('variants.*')
            ->selectRaw('coalesce(shop.qty, 0) as shop_qty, coalesce(warehouse.qty, 0) as warehouse_qty')
            ->selectRaw("{$this->threshold} as threshold", $this->bindings);
    }

    /**
     * Quante sono e quante, tra queste, sono finite. Vuoto se nessun articolo in
     * vendita ha una soglia: è diverso da zero.
     *
     * @return array{low: int, out: int}|null
     */
    public function counts(): ?array
    {
        if (! $this->hasThresholds()) {
            return null;
        }

        return [
            'low' => $this->query()->count(),
            'out' => $this->query()->whereRaw('coalesce(shop.qty, 0) <= 0')->count(),
        ];
    }

    public function hasThresholds(): bool
    {
        return $this->watched()->whereRaw("{$this->threshold} > 0", $this->bindings)->exists();
    }

    /**
     * Un articolo disattivato non si riordina: non conta.
     *
     * @return Builder<Variant>
     */
    private function watched(): Builder
    {
        return Variant::query()
            ->join('products', 'products.id', '=', 'variants.product_id')
            ->where('variants.active', true)
            ->where('products.active', true);
    }
}
