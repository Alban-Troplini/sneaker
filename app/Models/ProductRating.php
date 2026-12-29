<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Il voto di un modello per un criterio. Lo scrive solo RatingService.
 *
 * @property int $id
 * @property int $product_id
 * @property int $rating_criterion_id
 * @property int $score da 1 a 5
 * @property string|null $note
 * @property int $user_id chi l'ha scritto per ultimo
 * @property CarbonImmutable $updated_at quando
 * @property-read RatingCriterion $criterion
 * @property-read User $user
 */
class ProductRating extends Model
{
    public const MIN = 1;

    public const MAX = 5;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'rating_criterion_id' => 'integer',
            'score' => 'integer',
            'user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<RatingCriterion, $this>
     */
    public function criterion(): BelongsTo
    {
        return $this->belongsTo(RatingCriterion::class, 'rating_criterion_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
