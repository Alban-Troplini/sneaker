<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * La categoria decide le taglie dei suoi prodotti.
 *
 * @property int $id
 * @property string $name
 * @property int|null $parent_id
 * @property int $size_system_id
 * @property int|null $min_stock soglia di sotto scorta; vuota vale quella di sopra, zero nessun avviso
 * @property-read SizeSystem $sizeSystem
 */
#[Fillable(['name', 'parent_id', 'size_system_id', 'min_stock'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'size_system_id' => 'integer',
            'min_stock' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<SizeSystem, $this>
     */
    public function sizeSystem(): BelongsTo
    {
        return $this->belongsTo(SizeSystem::class);
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
