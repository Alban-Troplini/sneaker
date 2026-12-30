<?php

namespace App\Support;

use Illuminate\Translation\Translator;

/**
 * Le traduzioni partono sempre dal testo italiano, che è la chiave dei file
 * `lang/xx.json`. Se una traduzione manca resta l'italiano.
 *
 * I messaggi di Laravel hanno codici (`validation.required`) o testi inglesi:
 * prima diventano italiani con `lang/it`, poi si traducono come gli altri.
 *
 * Lo stesso testo con due significati porta il contesto tra parentesi quadre in
 * fondo, "Stampa [menu]", che non si vede mai.
 */
class ShopTranslator extends Translator
{
    /** @var array<string, array<string, string>> le traduzioni già lette, per lingua */
    private array $texts = [];

    /**
     * @param  string  $key
     * @param  array<string, mixed>  $replace
     * @param  string|null  $locale
     * @param  bool  $fallback
     * @return string|array<array-key, mixed>
     */
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = $this->translated($this->italian($key), $locale ?: $this->locale);

        if (is_string($line)) {
            return $this->makeReplacements($line, $replace);
        }

        array_walk_recursive($line, function (mixed &$text) use ($replace): void {
            $text = $this->makeReplacements($text, $replace);
        });

        return $line;
    }

    /**
     * @return string|array<array-key, mixed>
     */
    private function italian(string $key): string|array
    {
        $this->load('*', '*', Languages::DEFAULT);
        $line = $this->loaded['*']['*'][Languages::DEFAULT][$key] ?? null;

        // Un codice di Laravel non ha spazi: tutto il resto è già un testo.
        if ($line !== null || preg_match('/^[\w\/:-]+\.[\w.*-]+$/', $key) !== 1) {
            return $line ?? $key;
        }

        $line = parent::get($key, [], Languages::DEFAULT, false);

        // Una regola che l'app non usa ancora: meglio l'inglese di un codice.
        return $line === $key ? parent::get($key, [], 'en', false) : $line;
    }

    /**
     * @param  string|array<array-key, mixed>  $line
     * @return string|array<array-key, mixed>
     */
    private function translated(string|array $line, string $locale): string|array
    {
        if (is_array($line)) {
            return array_map(fn (mixed $text) => is_string($text) || is_array($text) ? $this->translated($text, $locale) : $text, $line);
        }

        $this->texts[$locale] ??= $locale === Languages::DEFAULT ? [] : Languages::texts($locale);
        $text = $this->texts[$locale][$line] ?? '';

        return $text !== '' ? $text : (string) preg_replace('/ \[[^\]]+\]$/u', '', $line);
    }
}
