<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Un importo incassato, senza il resto. Le righe di una vendita sommano sempre
 * al suo totale.
 *
 * @property int $id
 * @property int|null $sale_id
 * @property int $register_session_id
 * @property PaymentMethod $method
 * @property int $amount_cents
 */
class Payment extends Model
{
    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Un pagamento non si modifica e non si elimina.');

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
            'register_session_id' => 'integer',
            'method' => PaymentMethod::class,
            'amount_cents' => 'integer',
        ];
    }
}
