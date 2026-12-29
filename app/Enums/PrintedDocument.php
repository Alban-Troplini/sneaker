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
    /** La ricevuta di un reso: `document_id` è il reso. */
    case Return = 'reso';
    /** `document_id` è la fattura o la nota di credito. */
    case Invoice = 'fattura';
}
