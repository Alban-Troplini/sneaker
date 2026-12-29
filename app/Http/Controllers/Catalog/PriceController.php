<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\PriceKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\PriceRequest;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\Variant;
use App\Services\PricingService;
use App\Support\PageLinks;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Prezzo base, prezzi delle varianti e storico di un modello.
 */
class PriceController extends Controller
{
    private const PER_PAGE = 25;

    public function edit(Product $product, PricingService $pricing): Response
    {
        $now = now();
        // Le righe future di una promozione non sono ancora storia: stanno sopra, con quella in corso.
        $history = $product->priceHistory()
            ->with(['variant.size', 'user', 'promotion'])
            ->where('valid_from', '<=', $now)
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
            'promotions' => $this->promotions($product, $pricing, $now),
            'history' => array_map(fn (PriceHistory $row) => [
                'id' => $row->id,
                'variant' => $row->variant ? "{$row->variant->color} {$row->variant->size->value}" : null,
                'price_cents' => $row->price_cents,
                'promotion' => $row->promotion?->name,
                'in_force' => $row->covers($now),
                'valid_from' => $row->valid_from->toIso8601String(),
                'valid_to' => $row->valid_to?->toIso8601String(),
                'user' => $row->user?->name,
            ], $history->items()),
            'pagination' => PageLinks::from($history),
        ]);
    }

    public function update(PriceRequest $request, Product $product, PricingService $pricing): RedirectResponse
    {
        $pricing->change(function () use ($request, $product, $pricing): void {
            $pricing->lock([$product->id]);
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

    /**
     * Gli sconti in corso e quelli già decisi, con il prezzo pieno di adesso.
     *
     * @return list<array<string, mixed>>
     */
    private function promotions(Product $product, PricingService $pricing, CarbonInterface $now): array
    {
        $rows = $product->priceHistory()
            ->with(['variant.size', 'promotion'])
            ->where('kind', PriceKind::Promotion)
            ->where('valid_to', '>', $now)
            ->orderBy('valid_from')
            ->orderBy('id')
            ->get();

        return array_values($rows->map(function (PriceHistory $row) use ($product, $pricing, $now): array {
            $running = $row->covers($now);
            $found = $running
                ? ($row->variant === null ? $pricing->productLowest([$product]) : $pricing->lowest([$row->variant]))
                : [];
            $lowest = $found[$row->variant_id ?? $product->id] ?? null;

            return [
                'id' => $row->id,
                'promotion_id' => $row->promotion_id,
                'name' => $row->promotion?->name,
                'variant' => $row->variant ? "{$row->variant->color} {$row->variant->size->value}" : null,
                'running' => $running,
                'list_price_cents' => $row->variant->price_cents ?? $product->base_price_cents,
                'price_cents' => $row->price_cents,
                // Prima dell'inizio può ancora cambiare: si vede nell'anteprima della promozione.
                'lowest' => $lowest?->toArray(),
                'valid_from' => $row->valid_from->toIso8601String(),
                'valid_to' => $row->valid_to?->toIso8601String(),
            ];
        })->all());
    }
}
