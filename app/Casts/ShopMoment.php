<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Una data nell'ora del negozio. L'ultima domenica di ottobre l'ora tra le 2 e
 * le 3 viene due volte, e nel database le due sono uguali: qui si legge sempre la
 * prima. PHP leggerebbe la seconda, e una promozione fermata alle 2:50
 * continuerebbe per un'altra ora.
 *
 * Inizio e fine decisi prima non cadono mai in quell'ora: lo vieta ShopTime.
 *
 * @implements CastsAttributes<CarbonImmutable, \DateTimeInterface|string>
 */
class ShopMoment implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        $moment = CarbonImmutable::parse($value);
        $earlier = $moment->setTimestamp($moment->getTimestamp() - 3600);

        return $earlier->format('Y-m-d H:i:s') === $moment->format('Y-m-d H:i:s') ? $earlier : $moment;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->format('Y-m-d H:i:s');
    }
}
