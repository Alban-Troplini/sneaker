<?php

namespace App\Enums;

/**
 * Lo stato di una stampa segue la cartella in cui si trova il suo file.
 */
enum PrintStatus: string
{
    case Pending = 'in_attesa';
    case Printed = 'stampata';
    case Failed = 'errore';
}
