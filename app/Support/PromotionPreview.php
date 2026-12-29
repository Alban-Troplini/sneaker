<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Promotion;
use App\Models\Variant;
use App\Services\PricingService;
use Illuminate\Database\Eloquent\Collection;

/**
 * Cosa farebbe una promozione prima di salvarla: per ogni articolo prezzo pieno,
 * prezzo scontato e minimo dei 30 giorni prima, con gli avvisi.
 */
class PromotionPreview
{
    /** Oltre, la pagina sarebbe troppo lunga: gli articoli con un avviso vengono prima. */
    private const MAX_ROWS = 300;

    public function __construct(private PricingService $pricing) {}

    /**
     * @param  int|null  $id  la promozione che si sta cambiando
     * @param  bool  $withCosts  solo per chi ha `costs.view`: dice se si va sotto il costo, mai qual è
     * @return array<string, mixed>
     */
    public function of(PromotionDraft $draft, ?int $id, bool $withCosts): array
    {
        $now = now()->toImmutable();
        $promotion = $draft->fill((new Promotion)->forceFill(['id' => $id]), $now);
        $start = $draft->startsAt->max($now);
        $scope = new PromotionScope($now);
        $products = PromotionScope::products($draft->productIds, $draft->categoryIds)
            ->where('active', true)
            ->with(['brand', 'variants' => fn ($variants) => $variants->where('active', true)->with('size')])
            ->orderBy('name')
            ->orderBy('id')
            ->get();
        $rows = [];

        foreach ($products->chunk(500) as $chunk) {
            $lowest = $this->pricing->lowestBefore($chunk->modelKeys(), $start, $id);

            foreach ($chunk as $product) {
                $others = array_values(array_filter(
                    $scope->of($product),
                    fn (Promotion $other) => $other->id !== $id && $other->starts_at->lt($draft->endsAt) && $other->ends_at->gt($start),
                ));

                foreach ($this->targets($product) as [$variant, $listCents, $variants]) {
                    $cents = $promotion->discounted($listCents);
                    $better = $this->better($others, $id, $listCents, $cents);

                    $rows[] = [
                        'key' => "{$product->id}-".($variant->id ?? 0),
                        'name' => $product->name,
                        'brand' => $product->brand->name,
                        'variant' => $variant === null ? null : "{$variant->color} {$variant->size->value}",
                        'list_price_cents' => $listCents,
                        'price_cents' => $cents,
                        'lowest' => $lowest($product->id, $variant?->id)?->toArray(),
                        'better' => $better === null ? null : [
                            'name' => $better->name,
                            'price_cents' => $better->discounted($listCents),
                            'starts_at' => $better->starts_at->toIso8601String(),
                            'ends_at' => $better->ends_at->toIso8601String(),
                        ],
                        ...($withCosts ? ['below_cost' => $this->isBelowCost($cents, $product->vat_rate, $variants)] : []),
                    ];
                }
            }
        }

        $warned = fn (array $row) => $row['better'] !== null || ($row['below_cost'] ?? false) || $row['price_cents'] === $row['list_price_cents'];
        usort($rows, fn (array $a, array $b) => $warned($b) <=> $warned($a));

        return [
            'starts_now' => $draft->active && $draft->startsAt->lte($now),
            'products' => $products->count(),
            'total' => count($rows),
            'rows' => array_slice($rows, 0, self::MAX_ROWS),
            'better' => count(array_filter($rows, fn (array $row) => $row['better'] !== null)),
            'unchanged' => count(array_filter($rows, fn (array $row) => $row['price_cents'] === $row['list_price_cents'])),
            ...($withCosts ? ['below_cost' => count(array_filter($rows, fn (array $row) => $row['below_cost'] ?? false))] : []),
        ];
    }

    /**
     * Il modello e, a parte, le varianti con un prezzo loro. Il prezzo del modello
     * non si mostra se nessuna variante lo usa.
     *
     * @return list<array{Variant|null, int, Collection<int, Variant>}>
     */
    private function targets(Product $product): array
    {
        $base = $product->variants->whereNull('price_cents');
        $own = $product->variants->whereNotNull('price_cents')->sortBy([['color', 'asc'], ['size.sort_order', 'asc']]);

        return [
            ...($base->isEmpty() && $own->isNotEmpty() ? [] : [[null, $product->base_price_cents, $base]]),
            ...$own->map(fn (Variant $variant) => [$variant, (int) $variant->price_cents, new Collection([$variant])])->values()->all(),
        ];
    }

    /**
     * L'altra promozione che, almeno per una parte del periodo, vincerebbe su
     * questa: costa meno o, a pari prezzo, c'era già.
     *
     * @param  list<Promotion>  $others
     */
    private function better(array $others, ?int $id, int $listCents, int $cents): ?Promotion
    {
        $winning = array_filter($others, fn (Promotion $other) => $other->discounted($listCents) < $listCents
            && ($other->discounted($listCents) < $cents
                || ($other->discounted($listCents) === $cents && ($id === null || $other->id < $id))));
        usort($winning, fn (Promotion $a, Promotion $b) => $a->discounted($listCents) <=> $b->discounted($listCents));

        return $winning[0] ?? null;
    }

    /**
     * Il costo medio è senza IVA e il prezzo la comprende: si confronta il prezzo
     * senza IVA, con numeri interi. Se il costo non si conosce, non si avvisa.
     *
     * @param  Collection<int, Variant>  $variants
     */
    private function isBelowCost(int $cents, int $vatRate, Collection $variants): bool
    {
        return $variants->contains(fn (Variant $variant) => $cents * 10_000 < (int) str_replace('.', '', $variant->avg_cost) * (100 + $vatRate));
    }
}
