<?php

namespace App\Support;

use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;

/**
 * Un reso come lo ha preparato la pagina, con gli importi che ha mostrato.
 */
readonly class ReturnDraft
{
    /**
     * @param  list<array{sale_line_id: int, qty: int, reason: ReturnReason, condition: ReturnCondition}>  $lines  righe tutte diverse
     * @param  array<int, int>  $items  i nuovi articoli di un cambio: pezzi per id della variante
     * @param  int  $cashCents  in contanti, pagati o ricevuti dal cliente
     * @param  int  $cardCents  sul POS, pagati o ricevuti dal cliente
     */
    public function __construct(
        public string $clientUuid,
        public array $lines,
        public int $totalCents,
        public array $items,
        public int $itemsTotalCents,
        public int $cashCents,
        public int $cardCents,
        public ?int $cashReceivedCents,
    ) {}
}
