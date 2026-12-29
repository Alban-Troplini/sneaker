<?php

namespace App\Support;

use App\Models\Variant;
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
     * @param  array<int, int>  $prices  centesimi per id della variante
     */
    public function __construct(
        public array $quantities,
        public Collection $variants,
        public array $prices,
        public int $totalCents,
    ) {}
}
