<?php

namespace App\Support;

use App\Enums\Permission;
use App\Http\Controllers\Till\TillController;
use App\Http\Middleware\RequirePasswordAfterPin;
use App\Models\Invoice;
use App\Models\Register;
use App\Models\Sale;
use App\Models\SaleReturn;
use Illuminate\Http\Request;

/**
 * Chi vede quali vendite, con le loro ricevute e fatture: ognuno le proprie,
 * l'amministratore quelle di tutti. Un reso è di chi l'ha registrato.
 */
class SaleAccess
{
    public function canSee(Request $request, Sale $sale): bool
    {
        return $sale->user_id === $request->user()->id || $this->seesAll($request);
    }

    public function canSeeReturn(Request $request, SaleReturn $return): bool
    {
        return $return->user_id === $request->user()->id || $this->seesAll($request);
    }

    /** Una fattura segue la sua vendita, una nota di credito il suo reso. */
    public function canSeeInvoice(Request $request, Invoice $invoice): bool
    {
        return $invoice->isCreditNote()
            ? $invoice->return !== null && $this->canSeeReturn($request, $invoice->return)
            : $invoice->sale !== null && $this->canSee($request, $invoice->sale);
    }

    public function seesAll(Request $request): bool
    {
        return $this->maySeeAll($request) && RequirePasswordAfterPin::isUnlocked($request);
    }

    /** Entrato con il PIN, l'amministratore deve prima confermare la password. */
    public function maySeeAll(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::ViewAllReports);
    }

    /**
     * Su quale cassa ristampare: quella di questo dispositivo o, se non ne ha
     * una, quella della vendita o del reso.
     */
    public function register(Request $request, Sale|SaleReturn $document): Register
    {
        return Register::query()->where('active', true)->find((int) $request->cookie(TillController::COOKIE))
            ?? $document->session->register;
    }
}
