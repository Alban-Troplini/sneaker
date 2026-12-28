<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use RuntimeException;

/**
 * Una stampa che adesso non si può fare: il messaggio dice perché.
 */
class PrintRefused extends RuntimeException
{
    public function report(): bool
    {
        // Non è un guasto dell'app: non va nei log.
        return true;
    }

    public function render(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return to_route('prints.index');
    }
}
