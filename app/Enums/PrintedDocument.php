<?php

namespace App\Enums;

/**
 * Cosa c'è in un PDF. Le fatture si aggiungono con i loro documenti.
 */
enum PrintedDocument: string
{
    /** `document_id` è il carico da cui nascono, se c'è. */
    case Labels = 'etichette';
    /** `document_id` è la vendita. */
    case Receipt = 'ricevuta';
}
