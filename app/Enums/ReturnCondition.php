<?php

namespace App\Enums;

/**
 * Com'è il pezzo che torna: decide in quale sede va.
 */
enum ReturnCondition: string
{
    case Sellable = 'vendibile';
    case Defective = 'difettoso';

    public function location(): LocationType
    {
        return match ($this) {
            self::Sellable => LocationType::Shop,
            self::Defective => LocationType::Defective,
        };
    }
}
