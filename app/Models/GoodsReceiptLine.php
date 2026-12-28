<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una variante arrivata, con il suo costo. Le righe dei carichi confermati
 * sono lo storico dei costi.
 *
 * @property int $id
 * @property int $goods_receipt_id
 * @property int $variant_id
 * @property int $qty
 * @property int $unit_cost_cents per pezzo, IVA esclusa
 * @property-read GoodsReceipt $receipt
 * @property-read Variant $variant
 */
#[Fillable(['variant_id', 'qty', 'unit_cost_cents'])]
class GoodsReceiptLine extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'goods_receipt_id' => 'integer',
            'variant_id' => 'integer',
            'qty' => 'integer',
            'unit_cost_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    /**
     * @return BelongsTo<Variant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }
}
