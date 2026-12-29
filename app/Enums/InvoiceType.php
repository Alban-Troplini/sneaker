<?php

namespace App\Enums;

/**
 * I documenti numerati, ognuno con la sua serie che riparte da 1 ogni anno.
 */
enum InvoiceType: string
{
    case Invoice = 'fattura';
    /** Nasce dal reso di una vendita con fattura e la corregge. */
    case CreditNote = 'nota_di_credito';

    /** Il nome del documento, per titoli e messaggi. */
    public function title(): string
    {
        return match ($this) {
            self::Invoice => 'Fattura',
            self::CreditNote => 'Nota di credito',
        };
    }
}
