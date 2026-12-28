<?php

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Un prezzo di vendita scritto a mano in euro.
 */
class Price implements ValidationRule
{
    /** 99.999,99 €: oltre è quasi certamente un errore di battitura. */
    private const MAX_CENTS = 9_999_999;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $cents = is_string($value) ? Money::toCents($value) : null;

        if ($cents === null) {
            $fail('Scrivi il prezzo in euro, per esempio 129,90.');
        } elseif ($cents === 0) {
            $fail('Il prezzo deve essere maggiore di zero.');
        } elseif ($cents > self::MAX_CENTS) {
            $fail('Il prezzo non può superare 99.999,99 €.');
        }
    }
}
