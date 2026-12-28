<?php

namespace App\Models;

use App\Support\ScanCode;
use Database\Factories\VariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Un modello in un colore e una taglia: è ciò che si vende e si conta.
 * Non si elimina, perché il suo codice può essere già su un'etichetta:
 * si disattiva con `active`.
 *
 * @property int $id
 * @property int $product_id
 * @property string $color
 * @property int $size_id
 * @property string $qr_code
 * @property int|null $price_cents se c'è, prevale sul prezzo del modello; lo scrive solo PricingService
 * @property string $avg_cost in euro, IVA esclusa; lo scrive solo CostService
 * @property bool $active
 * @property-read Product $product
 * @property-read Size $size
 * @property-read Collection<int, StockLevel> $stockLevels
 */
#[Fillable(['color', 'size_id', 'active'])]
#[Hidden(['avg_cost'])]
class Variant extends Model
{
    /** @use HasFactory<VariantFactory> */
    use HasFactory;

    /**
     * Il codice contiene l'id, che si conosce solo dopo l'inserimento: fino ad
     * allora c'è un segnaposto. Chi crea varianti lo fa in una transazione.
     */
    protected static function booted(): void
    {
        static::creating(function (Variant $variant): void {
            $variant->qr_code = 'tmp-'.Str::random(16);
        });

        static::created(function (Variant $variant): void {
            $variant->qr_code = ScanCode::make(ScanCode::VARIANT, $variant->id);
            $variant->saveQuietly();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'size_id' => 'integer',
            'price_cents' => 'integer',
            'avg_cost' => 'decimal:4',
            'active' => 'boolean',
        ];
    }

    /**
     * Come si chiama in un elenco. Servono già caricati `size` e `product.brand`.
     *
     * @return array{name: string, brand: string, color: string, size: string}
     */
    public function label(): array
    {
        return [
            'name' => $this->product->name,
            'brand' => $this->product->brand->name,
            'color' => $this->color,
            'size' => $this->size->value,
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Size, $this>
     */
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }

    /**
     * @return HasMany<StockLevel, $this>
     */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /**
     * @return HasMany<GoodsReceiptLine, $this>
     */
    public function receiptLines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class);
    }
}
