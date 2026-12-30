<?php

namespace App\Support;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\Variant;
use App\Services\PricingService;
use Illuminate\Database\Eloquent\Collection;

/**
 * Prezzo, con quello pieno se c'è una promozione, e pezzi per taglia e sede, per la ricerca, i trasferimenti, le
 * rettifiche e l'inventario. Lo vedono anche i venditori: niente costi e
 * fornitori.
 */
class StockOverview
{
    public function __construct(private PricingService $pricing) {}

    /**
     * @return list<array{id: int, name: string, type: string}>
     */
    public function locations(): array
    {
        return array_values(Location::query()->orderBy('id')->get()->map(fn (Location $location) => [
            'id' => $location->id,
            'name' => $location->title(),
            'type' => $location->type->value,
        ])->all());
    }

    /**
     * Di ogni modello le varianti attive e quelle disattivate di cui restano pezzi.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<int, int>  $variantIds  queste varianti ci sono sempre
     * @return list<array<string, mixed>>
     */
    public function products(Collection $products, array $variantIds = []): array
    {
        $products->load(['brand', 'variants.size', 'variants.stockLevels']);
        $variants = $products->flatMap(fn (Product $product) => $product->variants->each->setRelation('product', $product));
        $quotes = $this->pricing->quotes($variants);
        $productQuotes = $this->pricing->productQuotes($products);
        $lowest = $this->pricing->lowest($variants);
        $productLowest = $this->pricing->productLowest($products);

        return array_values($products->map(fn (Product $product) => [
            'id' => $product->id,
            'name' => $product->name,
            'brand' => $product->brand->name,
            ...$productQuotes[$product->id]->toArray(),
            'lowest' => ($productLowest[$product->id] ?? null)?->toArray(),
            'active' => $product->active,
            'photo_url' => $product->photoUrl(),
            'variants' => $product->variants
                ->filter(fn (Variant $variant) => $variant->active
                    || in_array($variant->id, $variantIds, true)
                    || $variant->stockLevels->contains(fn (StockLevel $level) => $level->qty !== 0))
                ->sortBy([['color', 'asc'], ['size.sort_order', 'asc']])
                ->map(fn (Variant $variant) => [
                    'id' => $variant->id,
                    'code' => $variant->qr_code,
                    'color' => $variant->color,
                    'size' => $variant->size->value,
                    'active' => $variant->active,
                    ...$quotes[$variant->id]->toArray(),
                    'lowest' => ($lowest[$variant->id] ?? null)?->toArray(),
                    // Solo le sedi in cui la merce è passata: le altre valgono zero.
                    'stock' => $variant->stockLevels->map(fn (StockLevel $level) => [
                        'location_id' => $level->location_id,
                        'qty' => $level->qty,
                    ])->values(),
                ])
                ->values(),
        ])->all());
    }
}
