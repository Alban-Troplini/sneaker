<?php

namespace App\Enums;

enum ReturnOutcome: string
{
    case Refund = 'rimborso';
    /** Con una nuova vendita: il cliente paga o riceve solo la differenza. */
    case Exchange = 'cambio';
}
