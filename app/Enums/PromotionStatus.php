<?php

namespace App\Enums;

/**
 * Non è salvato: lo decidono le date e l'orologio. Una promozione in corso o
 * finita è sempre attiva, perché da quando comincia non si può più disattivare.
 */
enum PromotionStatus: string
{
    case Inactive = 'non_attiva';
    case Planned = 'futura';
    case Running = 'in_corso';
    case Ended = 'finita';

    /** Ha già cambiato dei prezzi: vendite e storico la ricordano. */
    public function isUsed(): bool
    {
        return $this === self::Running || $this === self::Ended;
    }
}
