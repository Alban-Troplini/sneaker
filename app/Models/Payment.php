<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Un importo incassato, senza il resto, oppure rimborsato, con il segno meno. Le
 * righe di una vendita sommano sempre al suo totale; quelle di un reso al suo
 * totale con il segno meno.
 *
 * @property int $id
 * @property int|null $sale_id
 * @property int|null $return_id c'è l'uno o l'altro
 * @property int $register_session_id
 * @property PaymentMethod $method
 * @property int $amount_cents
 * @property bool $exchanged la parte di un reso che paga la nuova vendita: due righe opposte, nessun denaro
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
            'return_id' => 'integer',
            'register_session_id' => 'integer',
            'method' => PaymentMethod::class,
            'amount_cents' => 'integer',
            'exchanged' => 'boolean',
        ];
    }
}
