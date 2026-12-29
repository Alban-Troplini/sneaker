<?php

namespace App\Support;

use App\Enums\ReturnReason;
use App\Models\Sale;
use Carbon\CarbonImmutable;

/**
 * Fino a che giorno si può rendere, compreso. Il giorno della vendita non conta:
 * con 15 giorni, una vendita del 2 si rende fino al 17.
 */
class ReturnTerms
{
    /** La garanzia legale sui difetti. */
    public const WARRANTY_YEARS = 2;

    public function __construct(private ShopSettings $settings) {}

    public function lastDay(Sale $sale, ReturnReason $reason): CarbonImmutable
    {
        $day = $sale->sold_at->startOfDay();

        return $reason === ReturnReason::Defect
            ? $day->addYearsNoOverflow(self::WARRANTY_YEARS)
            : $day->addDays($this->settings->returnDays());
    }

    public function accepts(Sale $sale, ReturnReason $reason): bool
    {
        return today() <= $this->lastDay($sale, $reason);
    }
}
