<?php

namespace App\Support;

/**
 * Forma e cifra di controllo di partita IVA e codice fiscale. Non dice se
 * esistono davvero: quello lo sa solo l'Agenzia delle Entrate.
 */
class TaxCode
{
    /** Con l'omocodia, alcune cifre diventano lettere. */
    private const PERSON = '/^[A-Z]{6}[0-9LMNP-V]{2}[ABCDEHLMPRST][0-9LMNP-V]{2}[A-Z][0-9LMNP-V]{3}[A-Z]$/';

    /** Il valore dei caratteri in posizione dispari, da 0 a 9 e poi da A a Z. */
    private const ODD = [1, 0, 5, 7, 9, 13, 15, 17, 19, 21, 2, 4, 18, 20, 11, 3, 6, 8, 12, 14, 16, 10, 22, 25, 24, 23];

    public static function isVatNumber(string $value): bool
    {
        if (preg_match('/^\d{11}$/', $value) !== 1 || $value === '00000000000') {
            return false;
        }

        $sum = 0;

        foreach (str_split($value) as $index => $digit) {
            $number = (int) $digit * ($index % 2 === 0 ? 1 : 2);
            $sum += $number > 9 ? $number - 9 : $number;
        }

        return $sum % 10 === 0;
    }

    /**
     * Quello di una persona, di 16 caratteri.
     */
    public static function isPersonal(string $value): bool
    {
        if (preg_match(self::PERSON, $value) !== 1) {
            return false;
        }

        $sum = 0;

        foreach (str_split(substr($value, 0, 15)) as $index => $letter) {
            $number = ctype_digit($letter) ? (int) $letter : ord($letter) - ord('A');
            $sum += $index % 2 === 0 ? self::ODD[$number] : $number;
        }

        return $value[15] === chr(ord('A') + $sum % 26);
    }
}
