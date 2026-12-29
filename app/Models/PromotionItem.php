<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un prodotto o una categoria in promozione: uno dei due, mai insieme.
 *
 * @property int $id
 * @property int $promotion_id
 * @property int|null $product_id
 * @property int|null $category_id comprese le sue sottocategorie
 * @property-read Product|null $product
 */
class PromotionItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'promotion_id' => 'integer',
            'product_id' => 'integer',
            'category_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
