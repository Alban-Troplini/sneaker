<?php

namespace App\Http\Middleware;

use App\Support\Languages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * La lingua di chi ha fatto l'accesso; prima dell'accesso quella appena scelta o
 * l'ultima usata sul dispositivo.
 *
 * Gira due volte: per ogni richiesta, solo con il cookie, così la lingua è giusta
 * anche nelle pagine d'errore; poi dopo la sessione, quando si sa chi è.
 */
class SetLanguage
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $known = $request->hasSession()
            ? Languages::known($request->user()?->language) ?? Languages::chosen($request)
            : null;

        App::setLocale($known ?? Languages::known($request->cookie(Languages::COOKIE)) ?? Languages::DEFAULT);

        return $next($request);
    }
}
