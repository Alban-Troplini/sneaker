<?php

namespace App\Enums;

enum PromotionType: string
{
    case Percent = 'percentuale';
    case Fixed = 'prezzo_fisso';
}
