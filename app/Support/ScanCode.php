<?php

namespace App\Support;

/**
 * I codici stampati nei QR: una lettera e il numero su otto cifre, per esempio
 * V00001234. La lettera dice se si è letto un articolo o una vendita.
 */
class ScanCode
{
    public const VARIANT = 'V';

    public const SALE = 'S';

    /** Solo scritto sulle ricevute di reso: non è un QR da leggere in cassa. */
    public const RETURN = 'R';

    private const DIGITS = 8;

    public static function make(string $type, int $number): string
    {
        return $type.str_pad((string) $number, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Rimette in forma un codice letto o scritto a mano: "v1234" e "1234"
     * diventano V00001234. Null se non è un codice dell'app.
     *
     * @param  string  $default  la lettera da mettere a un numero che non ne ha
     */
    public static function normalize(string $text, string $default = self::VARIANT): ?string
    {
        $pattern = '/^(['.self::VARIANT.self::SALE.']?)0*(\d{1,'.self::DIGITS.'})$/';

        if (preg_match($pattern, strtoupper(trim($text)), $parts) !== 1) {
            return null;
        }

        return self::make($parts[1] ?: $default, (int) $parts[2]);
    }

    public static function isSale(string $code): bool
    {
        return str_starts_with($code, self::SALE);
    }
}
