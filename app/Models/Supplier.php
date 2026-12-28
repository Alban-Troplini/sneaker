<?php

namespace App\Models;

use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Non si elimina: si disattiva con `active`, così i carichi conservano il loro fornitore.
 *
 * @property int $id
 * @property string $name
 * @property string|null $vat_number
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $terms
 * @property bool $active
 * @property-read ProductSupplier $pivot solo se letto da `Product::suppliers()`
 */
#[Fillable(['name', 'vat_number', 'email', 'phone', 'terms', 'active'])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Product, $this, ProductSupplier>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)
            ->using(ProductSupplier::class)
            ->withPivot(ProductSupplier::FIELDS)
            ->withTimestamps();
    }

    /**
     * I fornitori che si possono scegliere per un prodotto: quelli attivi e quelli già collegati.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function selectableFor(Builder $query, Product $product): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('active', true)
            ->orWhereHas('products', fn (Builder $products) => $products->whereKey($product->id)));
    }
}
