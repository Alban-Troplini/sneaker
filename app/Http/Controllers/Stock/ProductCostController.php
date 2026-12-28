<?php

namespace App\Http\Controllers\Stock;

use App\Enums\ReceiptStatus;
use App\Http\Controllers\Controller;
use App\Models\GoodsReceiptLine;
use App\Models\Product;
use App\Models\Variant;
use App\Support\PageLinks;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Costo medio e giacenza delle varianti di un modello, con lo storico dei
 * costi: le righe dei carichi confermati.
 */
class ProductCostController extends Controller
{
    private const PER_PAGE = 25;

    public function show(Product $product): Response
    {
        $history = GoodsReceiptLine::query()
            ->select('goods_receipt_lines.*')
            ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_lines.goods_receipt_id')
            ->where('goods_receipts.status', ReceiptStatus::Confirmed)
            ->whereHas('variant', fn (Builder $variants) => $variants->where('product_id', $product->id))
            ->with(['receipt.supplier', 'variant.size'])
            ->orderByDesc('goods_receipts.received_at')
            ->orderByDesc('goods_receipt_lines.goods_receipt_id')
            ->orderBy('goods_receipt_lines.id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('products/costs', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
            ],
            'variants' => $product->variants()
                ->with('size')
                ->withSum('stockLevels as stock', 'qty')
                // Senza carichi il costo medio non esiste ancora: a zero sarebbe un errore.
                ->withExists(['receiptLines as has_cost' => fn (Builder $lines) => $lines
                    ->whereHas('receipt', fn (Builder $receipt) => $receipt->where('status', ReceiptStatus::Confirmed))])
                ->get()
                ->filter(fn (Variant $variant) => $variant->active || $variant->getAttribute('has_cost'))
                ->sortBy([['color', 'asc'], ['size.sort_order', 'asc']])
                ->map(fn (Variant $variant) => [
                    'id' => $variant->id,
                    'color' => $variant->color,
                    'size' => $variant->size->value,
                    'active' => $variant->active,
                    'stock' => (int) $variant->getAttribute('stock'),
                    'avg_cost' => $variant->getAttribute('has_cost') ? $variant->avg_cost : null,
                ])
                ->values(),
            'history' => array_map(fn (GoodsReceiptLine $line) => [
                'id' => $line->id,
                'receipt_id' => $line->goods_receipt_id,
                'received_at' => $line->receipt->received_at->toDateString(),
                'supplier' => $line->receipt->supplier->name,
                'variant' => "{$line->variant->color} {$line->variant->size->value}",
                'qty' => $line->qty,
                'unit_cost_cents' => $line->unit_cost_cents,
            ], $history->items()),
            'pagination' => PageLinks::from($history),
        ]);
    }
}
