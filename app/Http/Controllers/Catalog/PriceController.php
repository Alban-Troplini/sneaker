<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\PriceRequest;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\Variant;
use App\Services\PricingService;
use App\Support\PageLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Prezzo base, prezzi delle varianti e storico di un modello.
 */
class PriceController extends Controller
{
    private const PER_PAGE = 25;

    public function edit(Product $product): Response
    {
        $history = $product->priceHistory()
            ->with(['variant.size', 'user'])
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('products/prices', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
                'base_price_cents' => $product->base_price_cents,
            ],
            'variants' => $product->variants()
                ->with('size')
                ->where('active', true)
                ->get()
                ->sortBy([['color', 'asc'], ['size.sort_order', 'asc']])
                ->map(fn (Variant $variant) => [
                    'id' => $variant->id,
                    'color' => $variant->color,
                    'size' => $variant->size->value,
                    'price_cents' => $variant->price_cents,
                ])->values(),
            'history' => array_map(fn (PriceHistory $row) => [
                'id' => $row->id,
                'variant' => $row->variant ? "{$row->variant->color} {$row->variant->size->value}" : null,
                'price_cents' => $row->price_cents,
                'valid_from' => $row->valid_from->toIso8601String(),
                'valid_to' => $row->valid_to?->toIso8601String(),
                'user' => $row->user?->name,
            ], $history->items()),
            'pagination' => PageLinks::from($history),
        ]);
    }

    public function update(PriceRequest $request, Product $product, PricingService $pricing): RedirectResponse
    {
        DB::transaction(function () use ($request, $product, $pricing): void {
            $user = $request->user();
            $prices = $request->variantPrices();

            $pricing->setBasePrice($product, $request->basePriceCents(), $user);

            foreach ($product->variants()->whereKey(array_keys($prices))->orderBy('id')->get() as $variant) {
                $pricing->setVariantPrice($variant, $prices[$variant->id], $user);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Prezzi di {$product->name} salvati."]);

        return to_route('products.prices.edit', $product);
    }
}
