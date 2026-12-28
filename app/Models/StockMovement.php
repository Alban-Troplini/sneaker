<?php

namespace App\Models;

use App\Enums\MovementReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Una variazione di giacenza. La scrive solo StockService e non si tocca più:
 * un errore si corregge con un movimento contrario.
 *
 * @property int $id
 * @property int $variant_id
 * @property int $location_id
 * @property int $qty con segno: positiva se la merce entra
 * @property MovementReason $reason
 * @property string $source_type
 * @property int $source_id
 * @property string|null $note
 * @property int $user_id
 * @property-read Model $source il documento che ha creato il movimento
 */
class StockMovement extends Model
{
    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('I movimenti non si modificano e non si cancellano.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'variant_id' => 'integer',
            'location_id' => 'integer',
            'qty' => 'integer',
            'reason' => MovementReason::class,
            'source_id' => 'integer',
            'user_id' => 'integer',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
