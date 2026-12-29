<?php

namespace App\Rules;

use App\Support\TaxCode;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Partita IVA o codice fiscale: il messaggio dice cosa non torna.
 */
class ItalianTaxId implements ValidationRule
{
    private const VAT = 'vat';

    private const PERSON = 'person';

    private const COMPANY = 'company';

    private function __construct(private string $kind) {}

    public static function vatNumber(): self
    {
        return new self(self::VAT);
    }

    /** Il codice fiscale di una persona, di 16 caratteri. */
    public static function person(): self
    {
        return new self(self::PERSON);
    }

    /** Il codice fiscale di una ditta o di un ente: 11 cifre, oppure 16 caratteri per una ditta individuale. */
    public static function company(): self
    {
        return new self(self::COMPANY);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = is_string($value) ? $value : '';
        $length = mb_strlen($value);

        if ($this->kind === self::VAT) {
            if (preg_match('/^\d{11}$/', $value) !== 1) {
                $fail($length === 11
                    ? 'La partita IVA contiene solo cifre.'
                    : "La partita IVA ha 11 cifre: ne hai scritte {$length}.");
            } elseif (! TaxCode::isVatNumber($value)) {
                $fail('Partita IVA non valida: controlla le 11 cifre.');
            }

            return;
        }

        if ($this->kind === self::COMPANY && preg_match('/^\d{11}$/', $value) === 1) {
            if (! TaxCode::isVatNumber($value)) {
                $fail('Codice fiscale non valido: controlla le 11 cifre.');
            }
        } elseif ($length !== 16) {
            $fail($this->kind === self::PERSON
                ? "Il codice fiscale ha 16 caratteri: ne hai scritti {$length}."
                : "Il codice fiscale ha 11 cifre o 16 caratteri: ne hai scritti {$length}.");
        } elseif (! TaxCode::isPersonal($value)) {
            $fail('Codice fiscale non valido: controlla lettere e numeri.');
        }
    }
}
