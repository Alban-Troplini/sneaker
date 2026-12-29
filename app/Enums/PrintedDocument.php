<?php

namespace App\Enums;

/**
 * Cosa c'è in un PDF.
 */
enum PrintedDocument: string
{
    /** `document_id` è il carico da cui nascono, se c'è. */
    case Labels = 'etichette';
    /** `document_id` è la vendita. */
    case Receipt = 'ricevuta';
    /** `document_id` è la fattura. */
    case Invoice = 'fattura';
}
