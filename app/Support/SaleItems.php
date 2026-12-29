<?php

namespace App\Support;

use App\Models\Variant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Gli articoli di una vendita che sta per nascere, con i prezzi letti a varianti
 * già bloccate.
 */
readonly class SaleItems
{
    /**
     * @param  array<int, int>  $quantities  pezzi per id della variante
     * @param  Collection<int, Variant>  $variants  per id, con il prodotto caricato
     * @param  array<int, PriceQuote>  $prices  per id della variante
     * @param  CarbonImmutable  $at  il momento in cui valgono quei prezzi: è anche l'ora della vendita
     */
    public function __construct(
        public array $quantities,
        public Collection $variants,
        public array $prices,
        public int $totalCents,
        public CarbonImmutable $at,
    ) {}
}
