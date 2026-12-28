<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Merce spostata da una sede a un'altra. Lo crea solo TransferService, già con
 * i suoi movimenti: un errore si corregge con un trasferimento contrario.
 *
 * @property int $id
 * @property int $from_location_id
 * @property int $to_location_id
 * @property int $user_id
 * @property CarbonImmutable $created_at
 * @property-read Location $from
 * @property-read Location $to
 * @property-read User $user
 * @property-read Collection<int, TransferLine> $lines
 */
class Transfer extends Model
{
    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Un trasferimento non si modifica e non si cancella.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_location_id' => 'integer',
            'to_location_id' => 'integer',
            'user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TransferLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(TransferLine::class);
    }
}
