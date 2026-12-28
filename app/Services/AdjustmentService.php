<?php

namespace App\Services;

use App\Enums\MovementReason;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Rettifiche fatte a mano: un movimento per variante, con il motivo al posto
 * del documento. Il costo medio non cambia.
 */
class AdjustmentService
{
    /** Se due operazioni si bloccano a vicenda, MySQL ne annulla una: si riprova. */
    private const ATTEMPTS = 3;

    public function __construct(private StockService $stock) {}

    /**
     * @param  array<int, int>  $quantities  pezzi per id della variante, con segno
     * @param  bool  $acceptShortage  prosegue anche se la sede va sotto zero
     */
    public function adjust(
        Location $location,
        array $quantities,
        string $motive,
        User $user,
        bool $acceptShortage = false,
    ): void {
        ksort($quantities);

        DB::transaction(function () use ($location, $quantities, $motive, $user, $acceptShortage): void {
            $this->stock->lock(array_keys($quantities));

            if (! $acceptShortage) {
                $taken = array_filter($quantities, fn (int $qty) => $qty < 0);
                $this->stock->requireAvailable(array_map(abs(...), $taken), $location);
            }

            foreach ($quantities as $variantId => $qty) {
                $this->stock->move($variantId, $location, $qty, MovementReason::Adjustment, null, $user, $motive);
            }
        }, self::ATTEMPTS);
    }
}
