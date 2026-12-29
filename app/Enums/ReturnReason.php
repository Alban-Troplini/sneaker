<?php

namespace App\Enums;

/**
 * Perché il cliente rende un pezzo. Solo un difetto si accetta anche dopo il
 * termine di reso, entro la garanzia legale.
 */
enum ReturnReason: string
{
    case Size = 'taglia';
    case ChangedMind = 'ripensamento';
    case Defect = 'difetto';
}
