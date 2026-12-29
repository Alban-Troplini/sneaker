<?php

namespace App\Support;

use App\Enums\Permission;
use App\Http\Controllers\Till\TillController;
use App\Http\Middleware\RequirePasswordAfterPin;
use App\Models\Register;
use App\Models\Sale;
use Illuminate\Http\Request;

/**
 * Chi vede quali vendite, con le loro ricevute e fatture: ognuno le proprie,
 * l'amministratore quelle di tutti.
 */
class SaleAccess
{
    public function canSee(Request $request, Sale $sale): bool
    {
        return $sale->user_id === $request->user()->id || $this->seesAll($request);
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
     * una, quella della vendita.
     */
    public function register(Request $request, Sale $sale): Register
    {
        return Register::query()->where('active', true)->find((int) $request->cookie(TillController::COOKIE))
            ?? $sale->session->register;
    }
}
