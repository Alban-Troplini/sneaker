<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Il prezzo più basso dei 30 giorni prima di una promozione.
 */
readonly class LowestPrice
{
    /**
     * @param  CarbonImmutable|null  $since  solo se l'articolo è in vendita da meno di 30 giorni: da quando
     */
    public function __construct(public int $cents, public ?CarbonImmutable $since = null) {}

    /**
     * @return array{cents: int, since: string|null}
     */
    public function toArray(): array
    {
        return ['cents' => $this->cents, 'since' => $this->since?->toDateString()];
    }
}
