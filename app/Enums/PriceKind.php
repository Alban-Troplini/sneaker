<?php

namespace App\Enums;

/**
 * Tipo di prezzo nello storico. Le promozioni si aggiungono alla tappa 13.
 */
enum PriceKind: string
{
    case List = 'listino';
}
