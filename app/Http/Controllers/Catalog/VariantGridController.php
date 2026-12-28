<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\VariantGridRequest;
use App\Models\Product;
use App\Models\Size;
use App\Models\Variant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Colori e taglie di un modello, tutti insieme.
 */
class VariantGridController extends Controller
{
    public function edit(Product $product): Response
    {
        $variants = $product->variants()
            ->with('size')
            ->get()
            ->sortBy([['color', 'asc'], ['size.sort_order', 'asc']]);

        return Inertia::render('products/variants', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
            ],
            'sizes' => $product->category->sizeSystem->sizes->map(fn (Size $size) => $size->only('id', 'value')),
            // I colori restano nell'ordine in cui sono stati aggiunti.
            'colors' => $variants->sortBy('id')->groupBy('color')->map(fn (Collection $group, string $color) => [
                'original' => $color,
                'name' => $color,
                'size_ids' => $group->where('active', true)->pluck('size_id')->sort()->values(),
            ])->values(),
            'variants' => $variants->map(fn (Variant $variant) => [
                'id' => $variant->id,
                'code' => $variant->qr_code,
                'color' => $variant->color,
                'size' => $variant->size->value,
                'active' => $variant->active,
            ])->values(),
        ]);
    }

    /**
     * Una taglia tolta si disattiva e, se torna, riprende il suo codice.
     */
    public function update(VariantGridRequest $request, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($request, $product): void {
            foreach ($request->colors() as $color) {
                $existing = $product->variants
                    ->where('color', $color['original'])
                    ->keyBy('size_id');

                foreach ($existing as $variant) {
                    $variant->update([
                        'color' => $color['name'],
                        'active' => in_array($variant->size_id, $color['size_ids'], true),
                    ]);
                }

                foreach (array_diff($color['size_ids'], $existing->keys()->all()) as $sizeId) {
                    $product->variants()->create(['color' => $color['name'], 'size_id' => $sizeId]);
                }
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Colori e taglie di {$product->name} salvati."]);

        return to_route('products.variants.edit', $product);
    }
}
