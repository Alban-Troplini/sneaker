<?php

namespace App\Services;

use App\Enums\MovementReason;
use App\Enums\StockCountStatus;
use App\Exceptions\StockCountAlreadyConfirmed;
use App\Models\Location;
use App\Models\StockCount;
use App\Models\StockLevel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Inventario di una sede. Insieme alla conta si salvano i pezzi che risultano
 * in quel momento, e la conferma applica solo la differenza: così la merce può
 * muoversi mentre si conta.
 */
class StockCountService
{
    /** Se due operazioni si bloccano a vicenda, MySQL ne annulla una: si riprova. */
    private const ATTEMPTS = 3;

    public function __construct(private StockService $stock) {}

    /**
     * Apre l'inventario della sede o restituisce quello già aperto: con due
     * insieme la stessa differenza verrebbe corretta due volte.
     */
    public function open(Location $location, User $user): StockCount
    {
        return DB::transaction(function () use ($location, $user): StockCount {
            Location::query()->lockForUpdate()->findOrFail($location->id);

            $open = StockCount::query()
                ->where('location_id', $location->id)
                ->where('status', StockCountStatus::Open)
                ->lockForUpdate()
                ->first();

            if ($open !== null) {
                return $open;
            }

            $count = (new StockCount)->forceFill([
                'location_id' => $location->id,
                'status' => StockCountStatus::Open,
                'user_id' => $user->id,
            ]);
            $count->save();

            return $count;
        }, self::ATTEMPTS);
    }

    /**
     * Salva i pezzi contati. Una variante già contata riparte da capo, con la
     * giacenza di adesso; senza numero torna tra quelle non contate.
     *
     * @param  array<int, int|null>  $counted  pezzi per id della variante
     */
    public function count(StockCount $count, array $counted): void
    {
        DB::transaction(function () use ($count, $counted): void {
            $this->write($this->lockOpen($count), $counted);
        }, self::ATTEMPTS);
    }

    /**
     * Segna a zero ciò che risulta nella sede e non è stato contato.
     *
     * @param  array<int, int>|null  $variantIds  solo queste varianti; se manca, tutte
     */
    public function zeroUncounted(StockCount $count, ?array $variantIds = null): void
    {
        DB::transaction(function () use ($count, $variantIds): void {
            $open = $this->lockOpen($count);
            $ids = $this->uncounted($open)
                ->when($variantIds !== null, fn (Builder $query) => $query->whereIn('variant_id', $variantIds ?? []))
                ->pluck('variant_id')
                ->all();

            $this->write($open, array_fill_keys($ids, 0));
        }, self::ATTEMPTS);
    }

    /**
     * Le giacenze della sede, diverse da zero, che non sono ancora state contate.
     *
     * @return Builder<StockLevel>
     */
    public function uncounted(StockCount $count): Builder
    {
        return StockLevel::query()
            ->where('location_id', $count->location_id)
            ->whereNot('qty', 0)
            ->whereNotIn('variant_id', $count->lines()->select('variant_id'));
    }

    /**
     * Crea una rettifica per ogni differenza e chiude l'inventario. Ciò che
     * non è stato contato resta com'è.
     */
    public function confirm(StockCount $count, User $user): void
    {
        DB::transaction(function () use ($count, $user): void {
            $open = $this->lockOpen($count);
            $lines = $open->lines()->orderBy('variant_id')->get();
            $note = 'Inventario del '.$open->created_at->format('d/m/Y');

            $this->stock->lock($lines->pluck('variant_id')->all());

            foreach ($lines as $line) {
                if ($line->difference() !== 0) {
                    $this->stock->move($line->variant_id, $open->location, $line->difference(), MovementReason::Adjustment, $open, $user, $note);
                }
            }

            $open->forceFill(['status' => StockCountStatus::Confirmed, 'closed_at' => now()])->save();
        }, self::ATTEMPTS);
    }

    public function delete(StockCount $count): void
    {
        DB::transaction(function () use ($count): void {
            $open = $this->lockOpen($count);

            $open->lines()->delete();
            $open->delete();
        });
    }

    /**
     * @param  array<int, int|null>  $counted
     */
    private function write(StockCount $open, array $counted): void
    {
        $ids = array_keys($counted);
        $this->stock->lock($ids);
        $expected = $this->stock->levels($ids, $open->location);

        foreach ($counted as $variantId => $qty) {
            if ($qty === null) {
                $open->lines()->where('variant_id', $variantId)->delete();
            } else {
                $open->lines()->updateOrCreate(
                    ['variant_id' => $variantId],
                    ['expected_qty' => $expected[$variantId], 'counted_qty' => $qty],
                );
            }
        }
    }

    /**
     * Con la riga bloccata, due conferme insieme non creano due volte le rettifiche.
     */
    private function lockOpen(StockCount $count): StockCount
    {
        $current = StockCount::query()->lockForUpdate()->findOrFail($count->id);

        if ($current->isConfirmed()) {
            throw new StockCountAlreadyConfirmed($current);
        }

        return $current;
    }
}
