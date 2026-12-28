<?php

namespace App\Services;

use App\Enums\MovementReason;
use App\Enums\ReceiptStatus;
use App\Exceptions\ReceiptAlreadyConfirmed;
use App\Models\GoodsReceipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Bozza e conferma dei carichi. Giacenze e costi li affida a StockService e
 * CostService.
 */
class GoodsReceiptService
{
    /** Se due carichi si bloccano a vicenda, MySQL ne annulla uno: si riprova. */
    private const ATTEMPTS = 3;

    public function __construct(private StockService $stock, private CostService $costs) {}

    /**
     * Crea una bozza o ne sostituisce i dati e tutte le righe.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{variant_id: int, qty: int, unit_cost_cents: int}>  $lines
     */
    public function saveDraft(?GoodsReceipt $receipt, array $attributes, array $lines, User $user): GoodsReceipt
    {
        return DB::transaction(function () use ($receipt, $attributes, $lines, $user): GoodsReceipt {
            $draft = $receipt === null
                ? (new GoodsReceipt)->forceFill(['status' => ReceiptStatus::Draft, 'user_id' => $user->id])
                : $this->lockDraft($receipt);

            $draft->fill($attributes)->save();
            $draft->lines()->delete();
            $draft->lines()->createMany($lines);

            return $draft;
        });
    }

    public function deleteDraft(GoodsReceipt $receipt): void
    {
        DB::transaction(function () use ($receipt): void {
            $draft = $this->lockDraft($receipt);

            $draft->lines()->delete();
            $draft->delete();
        });
    }

    /**
     * Fa entrare la merce: movimenti, giacenze, costo medio e ultimo costo del
     * fornitore, tutto insieme o niente.
     */
    public function confirm(GoodsReceipt $receipt, User $user): void
    {
        DB::transaction(function () use ($receipt, $user): void {
            $draft = $this->lockDraft($receipt);
            $lines = $draft->lines()->with('variant')->orderBy('variant_id')->orderBy('id')->get();
            $draft->setRelation('lines', $lines);

            $stock = $this->stock->lock($lines->pluck('variant_id')->unique()->all());

            foreach ($lines as $line) {
                $this->costs->receive($line->variant_id, $stock[$line->variant_id], $line->qty, $line->unit_cost_cents);
                $this->stock->move($line->variant_id, $draft->location, $line->qty, MovementReason::Receipt, $draft, $user);
                $stock[$line->variant_id] += $line->qty;
            }

            $this->costs->updateSupplierCosts($draft);
            $draft->forceFill(['status' => ReceiptStatus::Confirmed])->save();
        }, self::ATTEMPTS);
    }

    /**
     * Con la riga bloccata, due conferme insieme non caricano la merce due volte.
     */
    private function lockDraft(GoodsReceipt $receipt): GoodsReceipt
    {
        $current = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id);

        if ($current->isConfirmed()) {
            throw new ReceiptAlreadyConfirmed($current);
        }

        return $current;
    }
}
