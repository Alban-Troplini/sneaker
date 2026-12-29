<?php

namespace App\Models;

use App\Casts\ShopMoment;
use App\Enums\PriceKind;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un prezzo e il periodo in cui è valso. Le righe le scrive solo PricingService.
 *
 * `valid_from` è compreso e `valid_to` è escluso. Le righe di una promozione si
 * scrivono in anticipo, con l'inizio e la fine già decisi: per questo una
 * promozione parte e finisce da sola.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $variant_id vuoto per il prezzo base del modello
 * @property int $price_cents
 * @property PriceKind $kind
 * @property int|null $promotion_id solo per una promozione
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_to vuoto se il prezzo è in vigore
 * @property int|null $user_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Variant|null $variant
 * @property-read Promotion|null $promotion
 * @property-read User|null $user
 */
#[Fillable(['product_id', 'variant_id', 'price_cents', 'kind', 'promotion_id', 'valid_from', 'valid_to', 'user_id'])]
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
            'promotion_id' => 'integer',
            'valid_from' => ShopMoment::class,
            'valid_to' => ShopMoment::class,
            'user_id' => 'integer',
            'created_at' => ShopMoment::class,
            'updated_at' => ShopMoment::class,
        ];
    }

    public function covers(CarbonInterface $moment): bool
    {
        return $this->valid_from->lte($moment) && ($this->valid_to === null || $this->valid_to->gt($moment));
    }

    /**
     * Come `covers`, per rileggere un momento passato. Le date sono al secondo:
     * se il prezzo è stato cambiato a mano proprio in quel secondo, vale quello
     * di prima. Un inizio o una fine decisi in anticipo valgono invece dal loro
     * secondo esatto.
     */
    public function covered(CarbonInterface $moment): bool
    {
        $begun = $this->valid_from->lt($moment)
            || ($this->valid_from->eq($moment) && $this->created_at->lt($this->valid_from));

        $over = $this->valid_to !== null && ($this->valid_to->lt($moment)
            || ($this->valid_to->eq($moment) && $this->updated_at->lt($this->valid_to)));

        return $begun && ! $over;
    }

    /**
     * @return BelongsTo<Promotion, $this>
     */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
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
