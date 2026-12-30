<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Languages;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;

/**
 * All'accesso, con il PIN o con la password: la lingua toccata un momento prima
 * diventa quella dell'utente. Il dispositivo ricorda l'ultima usata.
 */
class ApplyLanguage
{
    public function __construct(private Request $request) {}

    public function handle(Login $event): void
    {
        if (! $event->user instanceof User || ! $this->request->hasSession()) {
            return;
        }

        $chosen = Languages::chosen($this->request);
        Languages::forgetChoice($this->request);

        if ($chosen !== null && $chosen !== $event->user->language) {
            $event->user->forceFill(['language' => $chosen])->save();
        }

        $language = Languages::known($event->user->language) ?? Languages::DEFAULT;
        App::setLocale($language);
        Cookie::queue(Cookie::forever(Languages::COOKIE, $language));
    }
}
