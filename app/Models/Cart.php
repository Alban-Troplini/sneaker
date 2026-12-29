<?php

namespace App\Models;

use App\Enums\CartStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un carrello, attivo su una cassa o in sospeso. Lo scrive solo CartService,
 * che lo elimina quando si svuota: un carrello ha sempre almeno una riga.
 * Non contiene prezzi e non muove merce.
 *
 * @property int $id
 * @property int $register_id la cassa in cui è attivo o in cui è stato sospeso
 * @property int $user_id chi l'ha iniziato o, dopo una sospensione, chi l'ha sospeso
 * @property CartStatus $status
 * @property CarbonImmutable|null $suspended_at l'ultima sospensione; resta anche dopo la ripresa
 * @property-read Register $register
 * @property-read User $user
 * @property-read Collection<int, CartLine> $lines
 */
class Cart extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'register_id' => 'integer',
            'user_id' => 'integer',
            'status' => CartStatus::class,
            'suspended_at' => 'immutable_datetime',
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CartLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CartLine::class);
    }
}
