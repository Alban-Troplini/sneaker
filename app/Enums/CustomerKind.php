<?php

namespace App\Enums;

/**
 * A chi è intestata una fattura: cambia quali dati servono.
 */
enum CustomerKind: string
{
    case Person = 'privato';
    /** Anche associazioni ed enti, che possono avere solo il codice fiscale. */
    case Company = 'azienda';
}
