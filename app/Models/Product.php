<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Il modello, senza colore e taglia: quelli stanno nelle varianti.
 * Non si elimina: si disattiva con `active`.
 * Il prezzo lo scrive solo PricingService, perché ogni cambio va nello storico.
 *
 * @property int $id
 * @property string $name
 * @property int $brand_id
 * @property int $category_id
 * @property string|null $season
 * @property string|null $materials
 * @property string|null $description
 * @property string|null $image_path
 * @property int $base_price_cents IVA inclusa
 * @property int $vat_rate
 * @property bool $active
 * @property-read Brand $brand
 * @property-read Category $category
 * @property-read Collection<int, Variant> $variants
 * @property-read Collection<int, PriceHistory> $priceHistory
 * @property-read Collection<int, Supplier> $suppliers
 */
#[Fillable([
    'name', 'brand_id', 'category_id', 'season', 'materials', 'description',
    'image_path', 'vat_rate', 'active',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /** Aliquote IVA italiane in percentuale; la prima è quella proposta. */
    public const VAT_RATES = [22, 10, 5, 4];

    /** Disco privato: le foto si vedono solo dopo l'accesso. */
    public const PHOTO_DISK = 'local';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'brand_id' => 'integer',
            'category_id' => 'integer',
            'base_price_cents' => 'integer',
            'vat_rate' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<Variant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class);
    }

    /**
     * @return HasMany<PriceHistory, $this>
     */
    public function priceHistory(): HasMany
    {
        return $this->hasMany(PriceHistory::class);
    }

    /**
     * I costi stanno in `pivot`: vanno mostrati solo a chi ha `costs.view`.
     *
     * @return BelongsToMany<Supplier, $this, ProductSupplier>
     */
    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class)
            ->using(ProductSupplier::class)
            ->withPivot(ProductSupplier::FIELDS)
            ->withTimestamps();
    }

    /**
     * Ogni parola deve comparire nel nome o nella marca: "nike air" trova Air Max di Nike.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $text): void
    {
        foreach (preg_split('/\s+/u', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$word}%")
                ->orWhereHas('brand', fn (Builder $brand) => $brand->whereLike('name', "%{$word}%")));
        }
    }

    /**
     * L'indirizzo cambia con la foto, così il browser può tenerla in memoria.
     */
    public function photoUrl(): ?string
    {
        if ($this->image_path === null) {
            return null;
        }

        return route('products.photo', [
            'product' => $this->id,
            'v' => substr(md5($this->image_path), 0, 8),
        ], absolute: false);
    }
}
