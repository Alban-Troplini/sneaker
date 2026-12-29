<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Dall'apertura alla chiusura di una cassa. La scrive solo
 * RegisterSessionService: una sola aperta per cassa, e da chiusa non cambia più.
 *
 * @property int $id
 * @property int $register_id
 * @property int $opened_by
 * @property CarbonImmutable $opened_at
 * @property int $opening_cents il fondo iniziale
 * @property int|null $closed_by
 * @property CarbonImmutable|null $closed_at vuoto finché è aperta
 * @property int|null $counted_cents
 * @property int|null $expected_cents fondo più contanti incassati, al momento della chiusura
 * @property-read Register $register
 * @property-read User $opener
 * @property-read User|null $closer
 */
class RegisterSession extends Model
{
    protected static function booted(): void
    {
        static::updating(function (RegisterSession $session): void {
            if ($session->getOriginal('closed_at') !== null) {
                throw new LogicException('Una chiusura di cassa non si modifica.');
            }
        });

        static::deleting(fn () => throw new LogicException('Un\'apertura di cassa non si elimina.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'register_id' => 'integer',
            'opened_by' => 'integer',
            'opened_at' => 'immutable_datetime',
            'opening_cents' => 'integer',
            'closed_by' => 'integer',
            'closed_at' => 'immutable_datetime',
            'counted_cents' => 'integer',
            'expected_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Register, $this>
     */
    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('closed_at');
    }
}
