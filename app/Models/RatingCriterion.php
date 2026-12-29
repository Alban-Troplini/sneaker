<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una cosa da valutare nei prodotti di una categoria, per esempio "Suola".
 * Lo scrive solo RatingService. Se ha già dei voti non si elimina: si disattiva.
 *
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property int $sort_order
 * @property bool $active
 */
class RatingCriterion extends Model
{
    protected $table = 'rating_criteria';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'sort_order' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ProductRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(ProductRating::class);
    }
}
