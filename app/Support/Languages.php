<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

/**
 * Le lingue dell'app. L'italiano sta nel codice; ogni altra lingua è un file
 * `lang/xx.json`: aggiungere il file basta per vederla tra le scelte.
 */
class Languages
{
    public const DEFAULT = 'it';

    /** L'ultima lingua usata su questo dispositivo, per le pagine prima dell'accesso. */
    public const COOKIE = 'lingua';

    /** In sessione: la lingua toccata nella pagina di accesso, con l'ora. */
    private const CHOICE = 'language_choice';

    /** Dopo questi secondi la scelta non vale più: davanti alla cassa può esserci un altro. */
    private const CHOICE_SECONDS = 120;

    /**
     * @return non-empty-list<string>
     */
    public static function codes(): array
    {
        $files = array_map(fn (string $file) => basename($file, '.json'), glob(lang_path('*.json')) ?: []);

        return [self::DEFAULT, ...array_values(array_diff($files, [self::DEFAULT]))];
    }

    /**
     * Le lingue tra cui scegliere, ognuna con il suo nome: Italiano, Shqip.
     *
     * @return non-empty-list<array{code: string, name: string}>
     */
    public static function options(): array
    {
        return array_map(fn (string $code) => ['code' => $code, 'name' => __('Italiano [nome di questa lingua]', [], $code)], self::codes());
    }

    /** La stessa lingua se l'app la conosce, altrimenti niente. */
    public static function known(mixed $code): ?string
    {
        return is_string($code) && in_array($code, self::codes(), true) ? $code : null;
    }

    /**
     * Le traduzioni di una lingua. Un file rovinato non ferma il negozio: resta
     * l'italiano, e il test delle traduzioni lo segnala.
     *
     * @return array<string, string>
     */
    public static function texts(string $code): array
    {
        $file = lang_path("{$code}.json");

        $texts = File::exists($file) ? json_decode(File::get($file), true) : null;

        return is_array($texts) ? $texts : [];
    }

    /** Ricorda la lingua toccata prima dell'accesso: vale per chi entra subito dopo. */
    public static function choose(Request $request, string $code): void
    {
        $request->session()->put(self::CHOICE, ['code' => $code, 'at' => now()->unix()]);
    }

    public static function chosen(Request $request): ?string
    {
        $choice = $request->session()->get(self::CHOICE);

        return is_array($choice) && now()->unix() - $choice['at'] <= self::CHOICE_SECONDS
            ? self::known($choice['code'])
            : null;
    }

    public static function forgetChoice(Request $request): void
    {
        $request->session()->forget(self::CHOICE);
    }
}
