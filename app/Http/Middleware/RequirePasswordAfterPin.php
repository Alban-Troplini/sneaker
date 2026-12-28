<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;

class RequirePasswordAfterPin extends RequirePassword
{
    /** Chiave di sessione: vera se l'utente è entrato con il PIN. */
    public const SESSION_KEY = 'auth.pin';

    /**
     * Il PIN è breve e si digita davanti ai clienti: chi è entrato così deve
     * confermare la password prima di gestione, profilo e sicurezza.
     */
    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null)
    {
        if (! $request->session()->get(self::SESSION_KEY, false)) {
            return $next($request);
        }

        abort_if($request->user()?->password === null, 403);

        return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}
