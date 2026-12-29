<?php

namespace App\Support;

use Closure;
use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use LogicException;

/**
 * Un PDF disegnato a misura della carta, in millimetri: testi e QR.
 */
abstract class DrawnPdf
{
    /** Punti tipografici in un millimetro: è l'unità dei PDF. */
    protected const POINTS = 72 / 25.4;

    /** Un puntino delle stampanti a 203 dpi: i moduli del QR ne occupano un numero intero. */
    protected const DOT = 0.125;

    protected CPDF $canvas;

    protected string $regular;

    protected string $bold;

    private Dompdf $dompdf;

    private FontMetrics $metrics;

    public function __construct()
    {
        $this->dompdf = new Dompdf((new Options)
            // Di base scriverebbe dentro `vendor`.
            ->setFontCache(storage_path('framework/cache'))
            ->setIsFontSubsettingEnabled(true));
        $this->metrics = $this->dompdf->getFontMetrics();
        $this->regular = $this->font('normal');
        $this->bold = $this->font('bold');
    }

    protected function paper(float $width, float $height): void
    {
        $this->canvas = new CPDF([0, 0, $width * self::POINTS, $height * self::POINTS], 'portrait', $this->dompdf);
    }

    /**
     * @return non-empty-list<string>
     */
    protected function wrap(string $text, string $font, float $size, float $width): array
    {
        $lines = [];
        $line = '';

        foreach (preg_split('/\s+/u', trim($text)) ?: [$text] as $word) {
            $longer = ltrim("{$line} {$word}");

            if ($line !== '' && $this->textWidth($longer, $font, $size) > $width) {
                $lines[] = $line;
                $longer = $word;
            }

            $line = $longer;
        }

        return [...$lines, $line];
    }

    /**
     * @return Closure(): void
     */
    protected function text(float $x, float $y, string $text, string $font, float $size): Closure
    {
        return fn () => $this->canvas->text($x * self::POINTS, $y * self::POINTS, $text, $font, $size);
    }

    /**
     * Il QR: i moduli neri vicini diventano un rettangolo solo.
     *
     * @param  list<list<bool>>  $modules
     * @return Closure(): void
     */
    protected function squares(float $left, float $top, array $modules, float $module): Closure
    {
        $side = $module * self::POINTS;
        $rectangles = [];

        foreach ($modules as $y => $row) {
            $start = null;

            foreach ([...$row, false] as $x => $black) {
                if ($black) {
                    $start ??= $x;
                } elseif ($start !== null) {
                    $rectangles[] = [$left * self::POINTS + $start * $side, $top * self::POINTS + $y * $side, ($x - $start) * $side];
                    $start = null;
                }
            }
        }

        return function () use ($rectangles, $side): void {
            foreach ($rectangles as [$x, $y, $width]) {
                $this->canvas->filled_rectangle($x, $y, $width, $side, [0, 0, 0]);
            }
        };
    }

    protected function textWidth(string $text, string $font, float $size): float
    {
        return $this->metrics->getTextWidth($text, $font, $size) / self::POINTS;
    }

    private function font(string $style): string
    {
        return $this->metrics->getFont('DejaVu Sans', $style)
            ?? throw new LogicException('Manca il carattere DejaVu Sans, che fa parte di Dompdf.');
    }
}
