<?php

namespace App\Enums;

/**
 * Tipo di prezzo nello storico.
 */
enum PriceKind: string
{
    case List = 'listino';
    case Promotion = 'promozione';
}
