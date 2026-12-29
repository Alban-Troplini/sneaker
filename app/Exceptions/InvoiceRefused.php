<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Una fattura che non si può emettere o inviare: non è stato salvato niente e
 * il messaggio dice perché.
 */
class InvoiceRefused extends DomainException
{
    public function report(): bool
    {
        // Non è un guasto: non va nei log.
        return true;
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage(), 'changed' => false], 422);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return back();
    }
}
