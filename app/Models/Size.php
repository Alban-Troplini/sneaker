<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $size_system_id
 * @property string $value
 * @property int $sort_order
 */
#[Fillable(['value', 'sort_order'])]
class Size extends Model
{
    /**
     * @return BelongsTo<SizeSystem, $this>
     */
    public function sizeSystem(): BelongsTo
    {
        return $this->belongsTo(SizeSystem::class);
    }

    /**
     * @return HasMany<Variant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class);
    }
}
