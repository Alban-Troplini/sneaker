<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

/**
 * La cassa è stata disattivata mentre qualcuno la usava: ne va scelta un'altra.
 */
class RegisterUnavailable extends DomainException
{
    public function report(): bool
    {
        // Non è un guasto: non va nei log.
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
