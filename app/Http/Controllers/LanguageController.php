<?php

namespace App\Http\Controllers;

use App\Support\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    /**
     * Cambia la lingua di chi ha fatto l'accesso o, prima dell'accesso, quella di
     * chi sta per entrare. La pagina si ricarica da sola: vedi `version` in
     * HandleInertiaRequests.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $request->validate([
            'language' => ['required', 'string', Rule::in(Languages::codes())],
            'persona' => ['nullable', 'integer'],
            'cassa' => ['nullable', 'integer'],
        ]);

        $language = $request->string('language')->toString();
        Cookie::queue(Cookie::forever(Languages::COOKIE, $language));

        if ($request->user() !== null) {
            $request->user()->forceFill(['language' => $language])->save();

            return back();
        }

        Languages::choose($request, $language);

        // Nella pagina del PIN restano la persona e la cassa già toccate.
        $touched = array_filter($request->only(['persona', 'cassa']));

        return $touched === [] ? back() : to_route('pin.show', $touched);
    }
}
