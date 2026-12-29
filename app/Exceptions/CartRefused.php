<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

/**
 * Un'operazione che sul carrello non si può fare: il messaggio dice perché e
 * il carrello resta com'era.
 */
class CartRefused extends DomainException
{
    public function report(): bool
    {
        // Non è un guasto: non va nei log.
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
