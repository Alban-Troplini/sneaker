<?php

namespace App\Enums;

/**
 * Causale di un movimento. Ogni tappa che muove la merce aggiunge le sue.
 */
enum MovementReason: string
{
    case Receipt = 'carico';
}
