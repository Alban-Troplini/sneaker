<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * I pezzi di una variante nel carrello. Il prezzo non c'è: lo dice PricingService.
 *
 * @property int $id
 * @property int $cart_id
 * @property int $variant_id
 * @property int $qty
 * @property CarbonImmutable $created_at
 * @property-read Variant $variant
 */
class CartLine extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cart_id' => 'integer',
            'variant_id' => 'integer',
            'qty' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Variant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }
}
