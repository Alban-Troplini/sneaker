<?php

namespace App\Support;

use App\Models\Variant;

/**
 * Costo medio e margine di un modello con i prezzi di adesso, senza IVA. Solo per
 * chi ha `costs.view`.
 *
 * Contano le varianti di cui si conosce il costo, ognuna per i pezzi che ne
 * restano; se non ne resta nessuno pesano tutte uguali. Un costo a zero vuol dire
 * che non c'è mai stato un carico: senza un costo il margine non si calcola.
 */
readonly class ProductMargin
{
    private function __construct(
        public ?string $averageCost,
        public ?int $marginCents,
        public ?int $marginTenths,
        public int $known,
        public int $variants,
    ) {}

    /**
     * @param  array<int, Variant>  $variants  con `stock`, i pezzi in tutte le sedi
     * @param  array<int, PriceQuote>  $quotes  per id della variante
     */
    public static function of(array $variants, array $quotes, int $vatRate): self
    {
        $known = array_filter($variants, fn (Variant $variant) => (float) $variant->avg_cost > 0);

        if ($known === []) {
            return new self(null, null, null, 0, count($variants));
        }

        $stock = fn (Variant $variant) => max(0, (int) $variant->getAttribute('stock'));
        $inStock = array_sum(array_map($stock, $known)) > 0;
        $pieces = 0;
        $cost = 0.0;
        $net = 0.0;

        foreach ($known as $variant) {
            $weight = $inStock ? $stock($variant) : 1;
            $pieces += $weight;
            $cost += $weight * (float) $variant->avg_cost;
            $net += $weight * $quotes[$variant->id]->cents / (100 + $vatRate);
        }

        return new self(
            number_format($cost / $pieces, 4, '.', ''),
            (int) round(($net - $cost) / $pieces * 100),
            (int) round(($net - $cost) / $net * 1000),
            count($known),
            count($variants),
        );
    }

    /**
     * @return array{average_cost: string|null, margin_cents: int|null, margin_tenths: int|null, known: int, variants: int}
     */
    public function toArray(): array
    {
        return [
            'average_cost' => $this->averageCost,
            'margin_cents' => $this->marginCents,
            'margin_tenths' => $this->marginTenths,
            'known' => $this->known,
            'variants' => $this->variants,
        ];
    }
}
