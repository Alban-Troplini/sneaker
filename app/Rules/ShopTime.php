<?php

namespace App\Rules;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Data e ora scritte nel modulo, nell'ora del negozio. Nelle due notti in cui
 * cambia l'ora, l'ora che non esiste e quella che si ripete si rifiutano: non si
 * saprebbe quando cominciare o finire.
 */
class ShopTime implements ValidationRule
{
    public const FORMAT = 'Y-m-d\TH:i';

    public static function parse(string $value): ?CarbonImmutable
    {
        $time = CarbonImmutable::canBeCreatedFromFormat($value, self::FORMAT)
            ? CarbonImmutable::createFromFormat('!'.self::FORMAT, $value)
            : null;

        return $time instanceof CarbonImmutable ? $time : null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $time = is_string($value) ? self::parse($value) : null;

        if ($time === null || $time->year < 2000 || $time->year > 2100) {
            $fail('Scrivi data e ora.');

            return;
        }

        $hour = $time->format('H');

        if ($time->format(self::FORMAT) !== $value) {
            $fail('Quella notte si passa all\'ora legale e quest\'ora non esiste: scegline un\'altra.');
        } elseif (in_array($hour, array_map(fn (int $shift) => $time->setTimestamp($time->getTimestamp() + $shift)->format('H'), [-3600, 3600]), true)) {
            $fail('Quella notte finisce l\'ora legale e quest\'ora viene due volte: scegline un\'altra.');
        }
    }
}
