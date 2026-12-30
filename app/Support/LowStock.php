<?php

namespace App\Support;

use App\Models\StockLevel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gli articoli sotto scorta: in una sede ce ne sono meno della soglia. Senza una
 * soglia un articolo non è mai sotto scorta, neppure a zero.
 */
class LowStock
{
    /**
     * @return Builder<StockLevel>
     */
    public static function query(): Builder
    {
        return self::watched()->whereColumn('stock_levels.qty', '<', 'stock_levels.min_qty');
    }

    /** Falso se nessun articolo in vendita ha una soglia. */
    public static function hasThresholds(): bool
    {
        return self::watched()->exists();
    }

    /**
     * Un articolo disattivato non si riordina: non conta.
     *
     * @return Builder<StockLevel>
     */
    private static function watched(): Builder
    {
        return StockLevel::query()
            ->whereNotNull('stock_levels.min_qty')
            ->whereHas('variant', fn (Builder $query) => $query
                ->where('active', true)
                ->whereHas('product', fn (Builder $query) => $query->where('active', true)));
    }
}
