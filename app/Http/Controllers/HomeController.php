<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Porta ognuno alla sua pagina iniziale.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        return match (true) {
            $request->user()->hasPermission(Permission::ViewAllReports) => to_route('dashboard'),
            $request->user()->hasPermission(Permission::Sell) => to_route('till.show'),
            default => to_route('articles.index'),
        };
    }
}
