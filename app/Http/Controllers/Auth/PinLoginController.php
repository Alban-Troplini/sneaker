<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Till\TillController;
use App\Http\Middleware\RequirePasswordAfterPin;
use App\Http\Requests\Auth\PinLoginRequest;
use App\Models\Register;
use App\Models\User;
use App\Support\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

class PinLoginController extends Controller
{
    /**
     * Scelta della cassa e della persona, poi tastierino.
     */
    public function show(Request $request): Response
    {
        $registers = Register::query()->where('active', true)->orderBy('id')->get(['id', 'name']);

        $users = User::query()
            ->where('active', true)
            ->whereNotNull('pin_hash')
            ->orderBy('name')
            ->get(['id', 'name', 'language']);
        $person = $users->firstWhere('id', $request->integer('persona'));
        $chosen = Languages::chosen($request);

        // Toccato il proprio nome si vede la propria lingua, se non se ne è appena scelta un'altra.
        if ($person !== null && $chosen === null) {
            App::setLocale($person->preferredLocale());
        }

        return Inertia::render('auth/pin', [
            'registers' => $registers->map->only(['id', 'name']),
            'register_id' => ($registers->firstWhere('id', $request->integer('cassa'))
                ?? $registers->firstWhere('id', (int) $request->cookie(TillController::COOKIE)))?->id,
            'users' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'language' => $chosen ?? $user->preferredLocale(),
            ]),
            'person_id' => $person?->id,
        ]);
    }

    /**
     * Entra con il PIN.
     */
    public function store(PinLoginRequest $request): RedirectResponse
    {
        Auth::login($request->authenticate());

        $request->session()->regenerate();
        $request->session()->put(RequirePasswordAfterPin::SESSION_KEY, true);

        // La pagina chiesta prima dell'accesso può essere di un altro utente: si riparte dalla propria.
        $request->session()->forget('url.intended');

        if ($request->filled('register_id')) {
            Cookie::queue(Cookie::forever(TillController::COOKIE, (string) $request->integer('register_id')));
        }

        return to_route('home');
    }

    /**
     * Cambio rapido: esce e torna alla scelta della persona.
     */
    public function change(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('pin.show');
    }
}
