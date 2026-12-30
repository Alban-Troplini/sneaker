<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Variant;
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

    public function __invoke(LowStock $lowStock): Response
    {
        $variants = $lowStock->query()
            ->join('sizes', 'sizes.id', '=', 'variants.size_id')
            ->with(['size', 'product.brand'])
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->orderBy('variants.color')
            ->orderBy('sizes.sort_order')
            ->paginate(self::PER_PAGE);

        return Inertia::render('low-stock/index', [
            'variants' => array_map(fn (Variant $variant) => [
                'id' => $variant->id,
                ...$variant->label(),
                'code' => $variant->qr_code,
                'shop' => (int) $variant->getAttribute('shop_qty'),
                'warehouse' => (int) $variant->getAttribute('warehouse_qty'),
                'threshold' => (int) $variant->getAttribute('threshold'),
            ], $variants->items()),
            'pagination' => PageLinks::from($variants),
            'counts' => $lowStock->counts(),
        ]);
    }
}
