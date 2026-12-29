<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Una variante venduta, con i valori copiati al momento della vendita.
 *
 * @property int $id
 * @property int $sale_id
 * @property int $variant_id
 * @property int $qty
 * @property int $list_price_cents il prezzo di listino, IVA inclusa
 * @property int $unit_price_cents il prezzo pagato, IVA inclusa
 * @property int $vat_rate
 * @property string $unit_cost il costo medio in euro, IVA esclusa: solo per chi ha `costs.view`
 * @property bool $stock_anomaly in negozio ne risultavano meno di quelli venduti
 * @property bool $inactive l'articolo era disattivato, ma stava già nel carrello
 * @property-read Variant $variant
 */
#[Hidden(['unit_cost'])]
class SaleLine extends Model
{
    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Le righe di una vendita non si modificano e non si eliminano.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sale_id' => 'integer',
            'variant_id' => 'integer',
            'qty' => 'integer',
            'list_price_cents' => 'integer',
            'unit_price_cents' => 'integer',
            'vat_rate' => 'integer',
            'unit_cost' => 'decimal:4',
            'stock_anomaly' => 'boolean',
            'inactive' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Variant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }
}
