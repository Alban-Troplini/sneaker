<?php

namespace App\Enums;

/**
 * Causale di un movimento. Ogni tappa che muove la merce aggiunge le sue.
 */
enum MovementReason: string
{
    case Receipt = 'carico';
    /** Due movimenti: uscita, con segno meno, e entrata. */
    case Transfer = 'trasferimento';
    case Sale = 'vendita';
    /** In negozio se il pezzo è vendibile, altrimenti nei difettosi. */
    case Return = 'reso';
    /** Fatta a mano, con il motivo in `note`, o nata da un inventario. */
    case Adjustment = 'rettifica';
}
