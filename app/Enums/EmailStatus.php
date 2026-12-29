<?php

namespace App\Enums;

/**
 * Lo stato di un invio. In attesa vale anche mentre si riprova da soli.
 */
enum EmailStatus: string
{
    case Pending = 'in_attesa';
    case Sent = 'inviata';
    case Failed = 'errore';
}
