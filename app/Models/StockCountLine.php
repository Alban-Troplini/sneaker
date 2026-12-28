<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una variante contata. `expected_qty` è la giacenza nel momento in cui è
 * stata salvata la conta: così i movimenti successivi non cambiano la differenza.
 *
 * @property int $id
 * @property int $stock_count_id
 * @property int $variant_id
 * @property int $expected_qty può essere negativa
 * @property int $counted_qty
 * @property-read Variant $variant
 */
#[Fillable(['variant_id', 'expected_qty', 'counted_qty'])]
class StockCountLine extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stock_count_id' => 'integer',
            'variant_id' => 'integer',
            'expected_qty' => 'integer',
            'counted_qty' => 'integer',
        ];
    }

    /** Positiva se ci sono più pezzi di quelli che risultavano. */
    public function difference(): int
    {
        return $this->counted_qty - $this->expected_qty;
    }

    /**
     * @return BelongsTo<Variant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }
}
