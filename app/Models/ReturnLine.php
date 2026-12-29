<?php

namespace App\Models;

use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * I pezzi resi di una riga di vendita, con i valori copiati da quella riga.
 *
 * @property int $id
 * @property int $return_id
 * @property int $sale_line_id
 * @property int $qty
 * @property ReturnReason $reason
 * @property ReturnCondition $condition
 * @property int $unit_price_cents il prezzo pagato, IVA inclusa
 * @property int $vat_rate
 * @property string $unit_cost il costo della vendita, in euro e IVA esclusa: solo per chi ha `costs.view`
 * @property-read SaleLine $saleLine
 */
#[Hidden(['unit_cost'])]
class ReturnLine extends Model
{
    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Le righe di un reso non si modificano e non si eliminano.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'return_id' => 'integer',
            'sale_line_id' => 'integer',
            'qty' => 'integer',
            'reason' => ReturnReason::class,
            'condition' => ReturnCondition::class,
            'unit_price_cents' => 'integer',
            'vat_rate' => 'integer',
            'unit_cost' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<SaleLine, $this>
     */
    public function saleLine(): BelongsTo
    {
        return $this->belongsTo(SaleLine::class);
    }
}
