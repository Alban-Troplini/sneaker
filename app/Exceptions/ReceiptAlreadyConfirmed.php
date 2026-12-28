<?php

namespace App\Exceptions;

use App\Models\GoodsReceipt;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Per esempio una seconda conferma, o una modifica da una scheda rimasta aperta.
 */
class ReceiptAlreadyConfirmed extends DomainException
{
    public function __construct(private GoodsReceipt $receipt)
    {
        parent::__construct('Il carico è già confermato: non si può più cambiare.');
    }

    public function report(): bool
    {
        // Non è un guasto: non va nei log.
        return true;
    }

    public function render(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return to_route('receipts.show', $this->receipt);
    }
}
