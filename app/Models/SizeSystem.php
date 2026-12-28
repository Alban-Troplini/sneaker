<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Un elenco ordinato di taglie, per esempio "Scarpe EU" o "XS-XXL".
 *
 * @property int $id
 * @property string $name
 * @property-read Collection<int, Size> $sizes
 */
#[Fillable(['name'])]
class SizeSystem extends Model
{
    /**
     * @return HasMany<Size, $this>
     */
    public function sizes(): HasMany
    {
        return $this->hasMany(Size::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * Porta le taglie all'elenco dato, nell'ordine dato. Quelle già presenti
     * tengono il loro id, perché le varianti ci faranno riferimento.
     *
     * @param  list<string>  $values
     */
    public function syncSizes(array $values): void
    {
        $existing = $this->sizes()->get()->keyBy(fn (Size $size) => Str::lower($size->value));
        $wanted = array_map(Str::lower(...), $values);

        $existing->except($wanted)->each(fn (Size $size) => $size->delete());

        foreach ($values as $position => $value) {
            $size = $existing->get(Str::lower($value)) ?? $this->sizes()->make();
            $size->fill(['value' => $value, 'sort_order' => $position + 1])->save();
        }
    }
}
