<?php

namespace App\Enums;

/**
 * Stato di un carrello. Ogni cassa ne ha al massimo uno attivo.
 */
enum CartStatus: string
{
    case Active = 'attivo';
    case Suspended = 'sospeso';
}
