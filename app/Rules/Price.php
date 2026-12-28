<?php

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Un prezzo di vendita, o un costo, scritto a mano in euro.
 */
class Price implements ValidationRule
{
    /** 99.999,99 €: oltre è quasi certamente un errore di battitura. */
    private const MAX_CENTS = 9_999_999;

    /** @param  string  $noun  il nome usato nei messaggi, maschile come "prezzo" */
    public function __construct(private string $noun = 'prezzo') {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $cents = is_string($value) ? Money::toCents($value) : null;

        if ($cents === null) {
            $fail("Scrivi il {$this->noun} in euro, per esempio 129,90.");
        } elseif ($cents === 0) {
            $fail("Il {$this->noun} deve essere maggiore di zero.");
        } elseif ($cents > self::MAX_CENTS) {
            $fail("Il {$this->noun} non può superare 99.999,99 €.");
        }
    }
}
