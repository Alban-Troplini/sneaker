<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCode
{
    /** Il bordo bianco di 4 moduli è richiesto dallo standard: senza, i lettori faticano. */
    public const MARGIN = 4;

    public static function svg(string $text, int $size = 300): string
    {
        return (new Writer(new ImageRenderer(
            new RendererStyle($size, self::MARGIN),
            new SvgImageBackEnd,
        )))->writeString($text);
    }

    /**
     * I moduli del QR riga per riga, senza bordo: true è nero. Per i PDF, che
     * li disegnano a misura della stampante.
     *
     * @return list<list<bool>>
     */
    public static function modules(string $text): array
    {
        // Livello M: si legge anche con un angolo sporco o graffiato.
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M())->getMatrix();
        $rows = [];

        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            $row = [];

            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $row[] = $matrix->get($x, $y) === 1;
            }

            $rows[] = $row;
        }

        return $rows;
    }
}
