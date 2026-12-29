<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una cassa del negozio, con le stampanti che usa. Non si elimina: si
 * disattiva con CartService, che mette in sospeso il suo carrello.
 *
 * @property int $id
 * @property string $name
 * @property int|null $receipt_printer_id
 * @property int|null $invoice_printer_id
 * @property bool $active
 * @property-read Printer|null $receiptPrinter
 * @property-read Printer|null $invoicePrinter
 */
#[Fillable(['name', 'receipt_printer_id', 'invoice_printer_id', 'active'])]
class Register extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'receipt_printer_id' => 'integer',
            'invoice_printer_id' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Printer, $this>
     */
    public function receiptPrinter(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    /**
     * @return BelongsTo<Printer, $this>
     */
    public function invoicePrinter(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }
}
