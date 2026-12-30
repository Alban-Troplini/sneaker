<?php

namespace App\Models;

use App\Support\ScanCode;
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
 * @property int|null $min_stock soglia di sotto scorta; vuota vale quella della categoria, zero nessun avviso
 * @property bool $active
 * @property-read Brand $brand
 * @property-read Category $category
 * @property-read Collection<int, Variant> $variants
 * @property-read Collection<int, PriceHistory> $priceHistory
 * @property-read Collection<int, Supplier> $suppliers
 * @property-read Collection<int, ProductRating> $ratings
 */
#[Fillable([
    'name', 'brand_id', 'category_id', 'season', 'materials', 'description',
    'image_path', 'vat_rate', 'min_stock', 'active',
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
            'min_stock' => 'integer',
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
     * Anche i voti che adesso non contano. Solo per chi ha `ratings.manage`; le
     * medie le calcola RatingStats.
     *
     * @return HasMany<ProductRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(ProductRating::class);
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
     * Come `search`, ma trova anche il codice di una variante. Un numero può
     * essere un codice e anche un nome, come "574": vale per tutti e due.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function lookup(Builder $query, string $text): void
    {
        $code = ScanCode::normalize($text);

        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->search($text))
            ->when($code, fn (Builder $query, string $code) => $query
                ->orWhereHas('variants', fn (Builder $variants) => $variants->where('qr_code', $code))));
    }

    /**
     * Gli articoli in vendita e quelli disattivati di cui restano dei pezzi:
     * anche questi si cercano, si spostano e si contano.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function movable(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query
                ->where('active', true)
                ->whereHas('variants', fn (Builder $variants) => $variants->where('active', true)))
            ->orWhereHas('variants.stockLevels', fn (Builder $levels) => $levels->whereNot('qty', 0)));
    }

    /**
     * Gli articoli che si possono vendere, cioè attivi e con almeno una taglia attiva.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function sellable(Builder $query): void
    {
        $query->where('active', true)
            ->whereHas('variants', fn (Builder $variants) => $variants->where('active', true));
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
