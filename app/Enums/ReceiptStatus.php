<?php

namespace App\Enums;

/**
 * Stato di un carico: dopo la conferma non si torna in bozza.
 */
enum ReceiptStatus: string
{
    case Draft = 'bozza';
    case Confirmed = 'confermato';
}
