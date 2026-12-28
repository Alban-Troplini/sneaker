<?php

namespace App\Enums;

enum LocationType: string
{
    case Shop = 'negozio';
    case Warehouse = 'magazzino';
    case Defective = 'difettosi';
}
