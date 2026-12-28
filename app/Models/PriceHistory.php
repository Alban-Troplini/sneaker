<?php

namespace App\Models;

use App\Enums\PriceKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un prezzo e il periodo in cui è valso. Le righe le scrive solo PricingService.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $variant_id vuoto per il prezzo base del modello
 * @property int $price_cents
 * @property PriceKind $kind
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_to vuoto se il prezzo è in vigore
 * @property int|null $user_id
 * @property-read Variant|null $variant
 * @property-read User|null $user
 */
#[Fillable(['product_id', 'variant_id', 'price_cents', 'kind', 'valid_from', 'valid_to', 'user_id'])]
class PriceHistory extends Model
{
    protected $table = 'price_history';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'variant_id' => 'integer',
            'price_cents' => 'integer',
            'kind' => PriceKind::class,
            'valid_from' => 'immutable_datetime',
            'valid_to' => 'immutable_datetime',
            'user_id' => 'integer',
        ];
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
