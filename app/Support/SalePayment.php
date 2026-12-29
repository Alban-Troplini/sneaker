<?php

namespace App\Support;

/**
 * Come paga il cliente, con il totale e il carrello che la cassa gli ha mostrato.
 */
readonly class SalePayment
{
    public function __construct(
        public string $clientUuid,
        public int $cartId,
        public int $totalCents,
        public int $cashCents,
        public int $cardCents,
        public ?int $cashReceivedCents,
    ) {}
}
