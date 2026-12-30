<?php

namespace App\Enums;

/**
 * I periodi dei report, come stanno nell'indirizzo: `?periodo=settimana`.
 */
enum ReportPeriodKind: string
{
    case Today = 'oggi';
    case Yesterday = 'ieri';
    /** Da lunedì a domenica. */
    case Week = 'settimana';
    case Month = 'mese';
    case Year = 'anno';
    /** Due giorni scelti, tutti e due compresi: `&dal=2026-12-01&al=2026-12-24`. */
    case Dates = 'date';
}
