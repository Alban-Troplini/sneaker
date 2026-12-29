<?php

namespace App\Enums;

/**
 * I documenti numerati, ognuno con la sua serie. La nota di credito si aggiunge
 * qui con i resi: tabella e numerazione sono già pronte.
 */
enum InvoiceType: string
{
    case Invoice = 'fattura';
}
