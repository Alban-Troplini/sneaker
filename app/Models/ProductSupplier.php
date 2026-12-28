<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Le condizioni di un fornitore per un prodotto.
 *
 * @property int $product_id
 * @property int $supplier_id
 * @property string|null $supplier_code il codice del prodotto nel listino del fornitore
 * @property int|null $last_cost_cents per pezzo, IVA esclusa
 * @property int|null $lead_days
 * @property int|null $min_qty
 */
class ProductSupplier extends Pivot
{
    public const FIELDS = ['supplier_code', 'last_cost_cents', 'lead_days', 'min_qty'];

    public $incrementing = true;

    protected $table = 'product_supplier';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'supplier_id' => 'integer',
            'last_cost_cents' => 'integer',
            'lead_days' => 'integer',
            'min_qty' => 'integer',
        ];
    }
}
