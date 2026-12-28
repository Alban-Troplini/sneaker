<?php

namespace App\Enums;

/**
 * Stato di un inventario: dopo la conferma non si riapre.
 */
enum StockCountStatus: string
{
    case Open = 'aperto';
    case Confirmed = 'confermato';
}
