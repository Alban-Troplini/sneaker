<?php

namespace App\Services;

use App\Enums\PromotionStatus;
use App\Exceptions\PromotionRefused;
use App\Models\Promotion;
use App\Models\PromotionItem;
use App\Models\User;
use App\Support\PromotionDraft;
use App\Support\PromotionScope;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Unico punto che scrive promozioni e articoli inclusi. Dopo ogni modifica
 * PricingService riscrive nello storico i prezzi da adesso in poi.
 *
 * Finché non comincia, una promozione si cambia e si elimina liberamente. Da
 * quando comincia compare in vendite, ricevute e storico: allora si può solo
 * spostare la fine o fermarla, e per il resto se ne crea un'altra. Da finita non
 * si tocca più.
 */
class PromotionService
{
    public function __construct(private PricingService $pricing) {}

    public function create(PromotionDraft $draft, User $user): Promotion
    {
        return $this->pricing->change(fn (): Promotion => $this->write((new Promotion)->forceFill(['user_id' => $user->id]), $draft, [], $user));
    }

    public function update(Promotion $promotion, PromotionDraft $draft, User $user): Promotion
    {
        return $this->pricing->change(function () use ($promotion, $draft, $user): Promotion {
            $current = $this->current($promotion);

            return $this->write($current, $draft, $this->affected($current), $user);
        });
    }

    /**
     * Sposta la fine, anche di una promozione già in corso.
     */
    public function moveEnd(Promotion $promotion, CarbonImmutable $endsAt, User $user): void
    {
        $this->pricing->change(function () use ($promotion, $endsAt, $user): void {
            $current = $this->current($promotion);
            $affected = $this->affected($current);
            $this->pricing->lock($affected);
            $now = now()->toImmutable();

            if ($current->status($now) !== PromotionStatus::Running) {
                throw new PromotionRefused("{$current->name} non è in corso: la pagina ora è aggiornata.");
            }

            if ($endsAt->lte($now)) {
                throw ValidationException::withMessages(['ends_at' => 'La fine deve essere nel futuro. Per finirla subito premi Ferma adesso.']);
            }

            $current->forceFill(['ends_at' => $endsAt])->save();
            $this->pricing->syncPromotions($affected, $user, $now);
        });
    }

    /**
     * Da questo momento vale di nuovo il prezzo pieno, o un'altra promozione.
     */
    public function stop(Promotion $promotion, User $user): void
    {
        $this->pricing->change(function () use ($promotion, $user): void {
            $current = $this->current($promotion);
            $affected = $this->affected($current);
            $this->pricing->lock($affected);
            $now = now()->toImmutable()->startOfSecond();

            if ($current->status($now) !== PromotionStatus::Running) {
                throw new PromotionRefused("{$current->name} non è in corso: non c'è niente da fermare.");
            }

            $current->forceFill(['ends_at' => $now, 'stopped_at' => $now])->save();
            $this->pricing->syncPromotions($affected, $user, $now);
        });
    }

    public function delete(Promotion $promotion, User $user): void
    {
        $this->pricing->change(function () use ($promotion, $user): void {
            $current = $this->current($promotion);
            $affected = $this->affected($current);
            $this->pricing->lock($affected);
            $now = now()->toImmutable();
            $this->requireUnused($current, $now);

            // Prima si spegne: così spariscono le righe future dello storico, che la nominano.
            $current->forceFill(['active' => false])->save();
            $this->pricing->syncPromotions($affected, $user, $now);
            $current->items()->delete();
            $current->delete();
        });
    }

    /**
     * @param  array<int, int>  $before  i prodotti che aveva finora
     */
    private function write(Promotion $promotion, PromotionDraft $draft, array $before, User $user): Promotion
    {
        if ($draft->productIds === [] && $draft->categoryIds === []) {
            throw new InvalidArgumentException('Una promozione ha almeno un prodotto o una categoria.');
        }

        $after = PromotionScope::products($draft->productIds, $draft->categoryIds)->pluck('id')->all();
        $affected = array_values(array_unique([...$before, ...$after]));
        $this->pricing->lock($affected);

        // L'ora si legge dopo la fila: intanto una delle due ore può essere passata.
        $now = now()->toImmutable();
        $this->requireUnused($promotion, $now);

        if ($draft->active && $draft->endsAt->lte($now)) {
            throw ValidationException::withMessages(['ends_at' => 'La fine deve essere nel futuro.']);
        }

        $draft->fill($promotion, $now)->save();
        $promotion->items()->delete();

        foreach ([['product_id', $draft->productIds], ['category_id', $draft->categoryIds]] as [$column, $ids]) {
            foreach (array_unique($ids) as $id) {
                (new PromotionItem)->forceFill(['promotion_id' => $promotion->id, $column => $id])->save();
            }
        }

        $this->pricing->syncPromotions($affected, $user, $now);

        return $promotion;
    }

    private function requireUnused(Promotion $promotion, CarbonImmutable $now): void
    {
        if ($promotion->exists && $promotion->status($now)->isUsed()) {
            throw new PromotionRefused($promotion->status($now) === PromotionStatus::Running
                ? "{$promotion->name} è già cominciata: si può solo spostare la fine o fermarla."
                : "{$promotion->name} è finita: non si può più cambiare.");
        }
    }

    /**
     * Riletta dopo la fila: un'altra scheda può averla cambiata.
     */
    private function current(Promotion $promotion): Promotion
    {
        return Promotion::query()->with('items')->find($promotion->id)
            ?? throw new PromotionRefused('Questa promozione non c\'è più: l\'ha eliminata qualcun altro.');
    }

    /**
     * @return array<int, int>
     */
    private function affected(Promotion $promotion): array
    {
        return PromotionScope::products(
            $promotion->items->pluck('product_id')->filter()->values()->all(),
            $promotion->items->pluck('category_id')->filter()->values()->all(),
        )->pluck('id')->all();
    }
}
