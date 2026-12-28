<?php

namespace App\Support;

class Money
{
    /**
     * Legge un importo scritto a mano in euro: "129,90", "129.9", "1.299,90".
     * Lavora sul testo e non passa mai dai decimali in virgola mobile.
     */
    public static function toCents(string $value): ?int
    {
        $value = trim($value);

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $value) === 1) {
            $value = str_replace('.', '', $value);
        }

        if (preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/', $value, $parts) !== 1) {
            return null;
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }
}
