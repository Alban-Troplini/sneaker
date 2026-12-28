<?php

namespace App\Models;

use App\Enums\MovementReason;
use Carbon\CarbonImmutable;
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
 * @property string|null $source_type vuoto per una rettifica fatta a mano
 * @property int|null $source_id
 * @property string|null $note
 * @property int $user_id
 * @property CarbonImmutable $created_at
 * @property-read Model|null $source il documento che ha creato il movimento
 * @property-read Variant $variant
 * @property-read Location $location
 * @property-read User $user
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

    /**
     * @return BelongsTo<Variant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
