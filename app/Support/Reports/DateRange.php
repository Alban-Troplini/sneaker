<?php

namespace App\Support\Reports;

use Carbon\CarbonImmutable;

/**
 * Un tratto di tempo con l'inizio compreso e la fine esclusa, nell'ora del
 * negozio. Così due giorni vicini non si toccano e non lasciano buchi, e il
 * giorno del cambio dell'ora dura 23 o 25 ore senza conti speciali.
 */
readonly class DateRange
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}

    /** Dal primo all'ultimo giorno, tutti e due per intero. */
    public static function days(CarbonImmutable $first, CarbonImmutable $last): self
    {
        return new self($first->startOfDay(), $last->startOfDay()->addDay());
    }

    /** L'ultimo giorno compreso. */
    public function lastDay(): CarbonImmutable
    {
        return $this->to->subSecond()->startOfDay();
    }

    /** Quanti giorni di calendario tocca. */
    public function countDays(): int
    {
        // Arrotondato: con il cambio dell'ora la differenza non è un numero intero di giorni.
        return (int) round($this->from->startOfDay()->diffInDays($this->lastDay())) + 1;
    }

    public function contains(CarbonImmutable $moment): bool
    {
        return $moment >= $this->from && $moment < $this->to;
    }
}
