<?php

namespace App\Enums;

/**
 * Cosa c'è in un PDF. Ricevute e fatture si aggiungono con i loro documenti.
 */
enum PrintedDocument: string
{
    /** `document_id` è il carico da cui nascono, se c'è. */
    case Labels = 'etichette';
}
