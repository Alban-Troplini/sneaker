<?php

namespace App\Support;

use App\Models\Printer;
use Closure;
use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use LogicException;

/**
 * Disegna le etichette, una per pagina, a misura della carta. Le posizioni sono
 * pensate per 50 × 30 mm e si adattano agli altri formati.
 *
 * In alto marca e modello; in basso a sinistra colore, taglia e prezzo, a
 * destra il QR con sotto il suo codice. Niente costi e niente fornitori.
 */
class LabelPdf
{
    /** Punti tipografici in un millimetro: è l'unità dei PDF. */
    private const POINTS = 72 / 25.4;

    /** Un puntino delle stampanti a 203 dpi: i moduli del QR ne occupano un numero intero. */
    private const DOT = 0.125;

    private const MARGIN = 2;

    private CPDF $canvas;

    private FontMetrics $metrics;

    private string $regular;

    private string $bold;

    private float $width;

    private float $height;

    /** Quanto è grande questa etichetta rispetto a 50 × 30 mm. */
    private float $scale;

    private bool $empty = true;

    public function __construct(Printer $printer)
    {
        if ($printer->paper_height_mm === null) {
            throw new LogicException('Le etichette hanno bisogno di larghezza e altezza.');
        }

        $this->width = $printer->paper_width_mm;
        $this->height = $printer->paper_height_mm;
        $this->scale = min($this->width / 50, $this->height / 30);

        $dompdf = new Dompdf((new Options)
            // Di base scriverebbe dentro `vendor`.
            ->setFontCache(storage_path('framework/cache'))
            ->setIsFontSubsettingEnabled(true));

        $this->canvas = new CPDF([0, 0, $this->width * self::POINTS, $this->height * self::POINTS], 'portrait', $dompdf);
        $this->metrics = $dompdf->getFontMetrics();
        $this->regular = $this->font('normal');
        $this->bold = $this->font('bold');
    }

    /**
     * @param  array{name: string, brand: string, color: string, size: string}  $label
     */
    public function add(array $label, int $priceCents, string $code, int $copies): void
    {
        $draw = $this->layout($label, $priceCents, $code);

        for ($i = 0; $i < $copies; $i++) {
            if (! $this->empty) {
                $this->canvas->new_page();
            }

            $this->empty = false;
            array_walk($draw, fn (Closure $step) => $step());
        }
    }

    public function output(): string
    {
        return $this->canvas->output();
    }

    /**
     * Le misure si calcolano una volta sola, anche per molte copie.
     *
     * @param  array{name: string, brand: string, color: string, size: string}  $label
     * @return list<Closure(): void>
     */
    private function layout(array $label, int $priceCents, string $code): array
    {
        $unit = $this->scale;
        $modules = QrCode::modules($code);
        $module = $this->moduleSize();
        $qr = count($modules) * $module;
        $quiet = QrCode::MARGIN * $module;
        $qrLeft = $this->width - $quiet - $qr;
        $qrTop = $this->height - 3.9 * $unit - $qr;

        $left = self::MARGIN * $unit;
        $full = $this->width - 2 * $left;
        // Accanto al QR il testo si ferma prima del suo bordo bianco.
        $beside = $qrLeft - $quiet - $left;

        $codeSize = 5 * $unit;
        $codeLeft = $qrLeft + ($qr - $this->textWidth($code, $this->regular, $codeSize)) / 2;

        return [
            $this->line($left, 1.4 * $unit, mb_strtoupper($label['brand']), $this->bold, 6.5, 5, $full),
            ...$this->name($left, 4.1 * $unit, $label['name'], $full),
            $this->line($left, $this->height - 17 * $unit, $label['color'], $this->regular, 7, 5.5, $beside),
            // Taglia e prezzo si rimpiccioliscono, ma non si tagliano mai.
            $this->line($left, $this->height - 13.6 * $unit, 'Tg. '.$label['size'], $this->bold, 12, null, $beside),
            $this->line($left, $this->height - 8 * $unit, Money::format($priceCents), $this->bold, 15, null, $beside),
            $this->squares($qrLeft, $qrTop, $modules, $module),
            $this->text($codeLeft, $this->height - 3.3 * $unit, $code, $this->regular, $codeSize),
        ];
    }

    /**
     * Il modello, su due righe al massimo.
     *
     * @return list<Closure(): void>
     */
    private function name(float $x, float $y, string $name, float $width): array
    {
        $size = 8.0;
        $min = 6.5;

        do {
            $lines = $this->wrap($name, $this->bold, $size * $this->scale, $width);
            $fits = count($lines) <= 2
                && max(array_map(fn (string $line) => $this->textWidth($line, $this->bold, $size * $this->scale), $lines)) <= $width;
        } while (! $fits && ($size -= 0.25) >= $min);

        $size = max($size, $min);
        $lines = count($lines) > 1 ? [$lines[0], implode(' ', array_slice($lines, 1))] : $lines;

        return array_map(
            fn (string $line, int $row) => $this->line($x, $y + $row * 3.3 * $this->scale, $line, $this->bold, $size, $size, $width),
            $lines,
            array_keys($lines),
        );
    }

    /**
     * Una riga che non supera mai la larghezza: prima si rimpicciolisce e, sotto
     * il minimo, si taglia con i puntini. Senza minimo non si taglia.
     *
     * @return Closure(): void
     */
    private function line(float $x, float $y, string $text, string $font, float $size, ?float $min, float $width): Closure
    {
        while ($size > ($min ?? 1) && $this->textWidth($text, $font, $size * $this->scale) > $width) {
            $size -= 0.25;
        }

        $size *= $this->scale;

        if ($min !== null && $this->textWidth($text, $font, $size) > $width) {
            do {
                $text = mb_substr($text, 0, -1);
            } while ($text !== '' && $this->textWidth(rtrim($text).'…', $font, $size) > $width);

            $text = rtrim($text).'…';
        }

        return $this->text($x, $y, $text, $font, $size);
    }

    /**
     * @return non-empty-list<string>
     */
    private function wrap(string $text, string $font, float $size, float $width): array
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
    private function text(float $x, float $y, string $text, string $font, float $size): Closure
    {
        return fn () => $this->canvas->text($x * self::POINTS, $y * self::POINTS, $text, $font, $size);
    }

    /**
     * Il QR: i moduli neri vicini diventano un rettangolo solo.
     *
     * @param  list<list<bool>>  $modules
     * @return Closure(): void
     */
    private function squares(float $left, float $top, array $modules, float $module): Closure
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

    /**
     * Il lato di un modulo in millimetri: 5 puntini su 50 × 30 mm, mai meno di 3.
     */
    private function moduleSize(): float
    {
        return max(3, (int) floor(round(5 * $this->scale, 3))) * self::DOT;
    }

    private function textWidth(string $text, string $font, float $size): float
    {
        return $this->metrics->getTextWidth($text, $font, $size) / self::POINTS;
    }

    private function font(string $style): string
    {
        return $this->metrics->getFont('DejaVu Sans', $style)
            ?? throw new LogicException('Manca il carattere DejaVu Sans, che fa parte di Dompdf.');
    }
}
