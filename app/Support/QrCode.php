<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCode
{
    /** Il bordo bianco di 4 moduli è richiesto dallo standard: senza, i lettori faticano. */
    private const MARGIN = 4;

    public static function svg(string $text, int $size = 300): string
    {
        return (new Writer(new ImageRenderer(
            new RendererStyle($size, self::MARGIN),
            new SvgImageBackEnd,
        )))->writeString($text);
    }
}
