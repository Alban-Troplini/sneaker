<?php

namespace App\Services;

use App\Enums\MovementReason;
use App\Models\Location;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sposta la merce tra due sedi. Il costo medio non cambia, perché conta i
 * pezzi di tutte le sedi insieme.
 */
class TransferService
{
    /** Se due operazioni si bloccano a vicenda, MySQL ne annulla una: si riprova. */
    private const ATTEMPTS = 3;

    public function __construct(private StockService $stock) {}

    /**
     * Uscita e entrata di ogni variante, tutto insieme o niente.
     *
     * @param  array<int, int>  $quantities  pezzi per id della variante
     * @param  bool  $acceptShortage  prosegue anche se la partenza va sotto zero
     */
    public function transfer(
        Location $from,
        Location $to,
        array $quantities,
        User $user,
        bool $acceptShortage = false,
    ): Transfer {
        if ($from->is($to)) {
            throw new InvalidArgumentException('Partenza e arrivo devono essere sedi diverse.');
        }

        if ($quantities === [] || min($quantities) < 1) {
            throw new InvalidArgumentException('Un trasferimento sposta almeno un pezzo di ogni variante.');
        }

        ksort($quantities);

        return DB::transaction(function () use ($from, $to, $quantities, $user, $acceptShortage): Transfer {
            $this->stock->lock(array_keys($quantities));

            if (! $acceptShortage) {
                $this->stock->requireAvailable($quantities, $from);
            }

            $transfer = (new Transfer)->forceFill([
                'from_location_id' => $from->id,
                'to_location_id' => $to->id,
                'user_id' => $user->id,
            ]);
            $transfer->save();

            foreach ($quantities as $variantId => $qty) {
                $transfer->lines()->create(['variant_id' => $variantId, 'qty' => $qty]);
                $this->stock->move($variantId, $from, -$qty, MovementReason::Transfer, $transfer, $user);
                $this->stock->move($variantId, $to, $qty, MovementReason::Transfer, $transfer, $user);
            }

            return $transfer;
        }, self::ATTEMPTS);
    }
}
