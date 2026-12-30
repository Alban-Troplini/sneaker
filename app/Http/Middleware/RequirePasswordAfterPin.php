<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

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

        // Il tempo va passato qui: Laravel lo legge dalla configurazione solo per la sua classe.
        $passwordTimeoutSeconds = (int) ($passwordTimeoutSeconds ?? config()->integer('auth.password_timeout'));

        // Conta l'inattività: chi sta lavorando non viene interrotto a metà di un modulo.
        if (! $this->shouldConfirmPassword($request, $passwordTimeoutSeconds)) {
            $request->session()->passwordConfirmed();
        }

        return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }

    /**
     * Per le pagine aperte a tutti che all'amministratore mostrano di più.
     */
    public static function isUnlocked(Request $request): bool
    {
        $confirmed = Date::now()->unix() - $request->session()->get('auth.password_confirmed_at', 0);

        return ! $request->session()->get(self::SESSION_KEY, false)
            || $confirmed <= config()->integer('auth.password_timeout');
    }
}
