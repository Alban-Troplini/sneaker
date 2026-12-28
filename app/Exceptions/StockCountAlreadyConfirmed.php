<?php

namespace App\Exceptions;

use App\Models\StockCount;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Per esempio una seconda conferma, o una conta da una scheda rimasta aperta.
 */
class StockCountAlreadyConfirmed extends DomainException
{
    public function __construct(private StockCount $count)
    {
        parent::__construct("L'inventario è già confermato: non si può più cambiare.");
    }

    public function report(): bool
    {
        // Non è un guasto: non va nei log.
        return true;
    }

    public function render(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return to_route('stock-counts.show', $this->count);
    }
}
