<?php

namespace App\Enums;

/**
 * Come si dividono i margini, come sta nell'indirizzo: `?vista=marca`.
 */
enum MarginView: string
{
    case Category = 'categoria';
    case Brand = 'marca';
    case Product = 'prodotto';
}
