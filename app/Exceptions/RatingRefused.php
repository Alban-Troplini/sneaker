<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Criteri o voti cambiati nel frattempo: non è stato salvato niente e il
 * messaggio dice perché.
 */
class RatingRefused extends DomainException
{
    public function report(): bool
    {
        // Non è un guasto: non va nei log.
        return true;
    }

    public function render(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return back();
    }
}
