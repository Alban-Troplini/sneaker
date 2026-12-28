<?php

namespace App\Models;

use App\Enums\StockCountStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * L'inventario di una sede. Si apre, si conta e si conferma con
 * StockCountService; da confermato non cambia più.
 *
 * @property int $id
 * @property int $location_id
 * @property StockCountStatus $status
 * @property int $user_id
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property-read Location $location
 * @property-read User $user
 * @property-read Collection<int, StockCountLine> $lines
 */
class StockCount extends Model
{
    protected static function booted(): void
    {
        $refuse = function (StockCount $count): void {
            if ($count->getOriginal('status') === StockCountStatus::Confirmed) {
                throw new LogicException('Un inventario confermato non si modifica e non si cancella.');
            }
        };

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location_id' => 'integer',
            'status' => StockCountStatus::class,
            'user_id' => 'integer',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public function isConfirmed(): bool
    {
        return $this->status === StockCountStatus::Confirmed;
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<StockCountLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }
}
