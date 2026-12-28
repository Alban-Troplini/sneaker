<?php

namespace App\Services;

use App\Enums\MovementReason;
use App\Models\Location;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Unico punto che scrive movimenti e giacenze.
 */
class StockService
{
    /**
     * Blocca le varianti fino alla fine della transazione, sempre in ordine di
     * id per evitare blocchi incrociati, e dice quanti pezzi ce ne sono in
     * tutte le sedi insieme. Va chiamato prima di `move`.
     *
     * Si blocca la variante, e non solo la giacenza, perché la riga della
     * giacenza nasce con il primo movimento e prima non c'è nulla da bloccare.
     *
     * @param  array<int, int>  $variantIds
     * @return array<int, int> pezzi per id della variante
     */
    public function lock(array $variantIds): array
    {
        $this->requireTransaction();

        $ids = Variant::query()->whereKey($variantIds)->orderBy('id')->lockForUpdate()->pluck('id')->all();

        // Anche questa lettura blocca: altrimenti MySQL darebbe i valori di inizio transazione.
        $levels = StockLevel::query()
            ->whereIn('variant_id', $ids)
            ->orderBy('variant_id')
            ->orderBy('location_id')
            ->lockForUpdate()
            ->get();

        $totals = array_fill_keys($ids, 0);

        foreach ($levels as $level) {
            $totals[$level->variant_id] += $level->qty;
        }

        return $totals;
    }

    /**
     * Registra il movimento e aggiorna la giacenza della sede.
     *
     * @param  int  $qty  positiva se la merce entra, negativa se esce
     * @param  Model  $source  il documento da cui nasce il movimento
     */
    public function move(
        int $variantId,
        Location $location,
        int $qty,
        MovementReason $reason,
        Model $source,
        User $user,
        ?string $note = null,
    ): void {
        $this->requireTransaction();

        if ($qty === 0) {
            throw new InvalidArgumentException('Un movimento non può essere di zero pezzi.');
        }

        (new StockMovement)->forceFill([
            'variant_id' => $variantId,
            'location_id' => $location->id,
            'qty' => $qty,
            'reason' => $reason,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'note' => $note,
            'user_id' => $user->id,
        ])->save();

        $level = ['variant_id' => $variantId, 'location_id' => $location->id];

        StockLevel::query()->insertOrIgnore([...$level, 'qty' => 0, 'created_at' => now(), 'updated_at' => now()]);
        StockLevel::query()->where($level)->increment('qty', $qty);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Le giacenze si cambiano solo dentro una transazione.');
        }
    }
}
