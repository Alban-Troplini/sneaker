<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\StockLevel;
use App\Support\LowStock;
use App\Support\PageLinks;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gli articoli sotto scorta, solo da leggere.
 */
class LowStockController extends Controller
{
    private const PER_PAGE = 50;

    public function __invoke(): Response
    {
        $levels = LowStock::query()
            ->join('variants', 'variants.id', '=', 'stock_levels.variant_id')
            ->join('products', 'products.id', '=', 'variants.product_id')
            ->join('sizes', 'sizes.id', '=', 'variants.size_id')
            ->with(['location', 'variant.size', 'variant.product.brand'])
            ->select('stock_levels.*')
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->orderBy('variants.color')
            ->orderBy('sizes.sort_order')
            ->orderBy('stock_levels.location_id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('low-stock/index', [
            'levels' => array_map(fn (StockLevel $level) => [
                ...$level->only(['id', 'qty', 'min_qty']),
                ...$level->variant->label(),
                'code' => $level->variant->qr_code,
                'location' => $level->location->name,
            ], $levels->items()),
            'pagination' => PageLinks::from($levels),
            'has_thresholds' => LowStock::hasThresholds(),
        ]);
    }
}
