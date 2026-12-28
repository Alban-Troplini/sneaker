<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quanti pezzi di una variante ci sono in una sede: è la somma dei movimenti.
 * La quantità la scrive solo StockService.
 *
 * @property int $id
 * @property int $variant_id
 * @property int $location_id
 * @property int $qty può essere negativa
 * @property int|null $min_qty
 * @property-read Variant $variant
 */
class StockLevel extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'variant_id' => 'integer',
            'location_id' => 'integer',
            'qty' => 'integer',
            'min_qty' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<Variant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }
}
