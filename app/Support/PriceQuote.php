<?php

namespace App\Support;

/**
 * Il prezzo di un articolo in un certo momento: quello pieno, quello da pagare
 * e la promozione che fa la differenza.
 */
readonly class PriceQuote
{
    /**
     * @param  string|null  $promotion  il nome; manca anche quando i prezzi si leggono per vendere, dove basta l'id
     */
    public function __construct(
        public int $listCents,
        public int $cents,
        public ?int $promotionId = null,
        public ?string $promotion = null,
    ) {}

    /**
     * Per le pagine. Lo vedono i venditori: niente costi.
     *
     * @return array{price_cents: int, list_price_cents: int, promotion: string|null}
     */
    public function toArray(): array
    {
        return [
            'price_cents' => $this->cents,
            'list_price_cents' => $this->listCents,
            'promotion' => $this->promotion,
        ];
    }
}
