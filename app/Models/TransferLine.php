<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una variante trasferita: genera un'uscita e un'entrata.
 *
 * @property int $id
 * @property int $transfer_id
 * @property int $variant_id
 * @property int $qty
 * @property-read Variant $variant
 */
#[Fillable(['variant_id', 'qty'])]
class TransferLine extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transfer_id' => 'integer',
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
