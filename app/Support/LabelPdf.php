<?php

namespace App\Support;

use App\Models\Printer;
use Closure;
use LogicException;

/**
 * Disegna le etichette, una per pagina, a misura della carta. Le posizioni sono
 * pensate per 50 × 30 mm e si adattano agli altri formati.
 *
 * In alto marca e modello; in basso a sinistra colore, taglia e prezzo, a
 * destra il QR con sotto il suo codice. In promozione il prezzo pieno barrato sta
 * sopra quello scontato e, sotto, c'è il minimo dei 30 giorni prima. Niente costi
 * e niente fornitori.
 */
class LabelPdf extends DrawnPdf
{
    private const MARGIN = 2;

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

        parent::__construct();
        $this->paper($this->width, $this->height);
    }

    /**
     * @param  array{name: string, brand: string, color: string, size: string}  $label
     * @param  LowestPrice|null  $lowest  solo per un prezzo in promozione
     */
    public function add(array $label, PriceQuote $price, string $code, int $copies, ?LowestPrice $lowest = null): void
    {
        $draw = $this->layout($label, $price, $code, $lowest);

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
    private function layout(array $label, PriceQuote $price, string $code, ?LowestPrice $lowest): array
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
            ...($price->cents < $price->listCents
                ? $this->promotion($left, $label, $price, $lowest, $beside)
                : [
                    $this->line($left, $this->height - 17 * $unit, $label['color'], $this->regular, 7, 5.5, $beside),
                    // Taglia e prezzo si rimpiccioliscono, ma non si tagliano mai.
                    $this->line($left, $this->height - 13.6 * $unit, 'Tg. '.$label['size'], $this->bold, 12, null, $beside),
                    $this->line($left, $this->height - 8 * $unit, Money::format($price->cents), $this->bold, 15, null, $beside),
                ]),
            $this->squares($qrLeft, $qrTop, $modules, $module),
            $this->text($codeLeft, $this->height - 3.3 * $unit, $code, $this->regular, $codeSize),
        ];
    }

    /**
     * Colore, taglia e prezzi di un'etichetta in promozione.
     *
     * @param  array{name: string, brand: string, color: string, size: string}  $label
     * @return list<Closure(): void>
     */
    private function promotion(float $left, array $label, PriceQuote $price, ?LowestPrice $lowest, float $width): array
    {
        $unit = $this->scale;
        $full = Money::format($price->listCents);
        $fullTop = $this->height - 12.4 * $unit;
        $size = 7.0;

        while ($size > 1 && $this->textWidth($full, $this->regular, $size * $unit) > $width) {
            $size -= 0.25;
        }

        $fullWidth = $this->textWidth($full, $this->regular, $size * $unit) * self::POINTS;
        // A metà delle cifre: il testo comincia più in alto, con lo spazio degli accenti.
        $strike = $fullTop * self::POINTS + 0.8 * $size * $unit;

        return [
            $this->line($left, $this->height - 18.6 * $unit, $label['color'], $this->regular, 7, 5.5, $width),
            $this->line($left, $this->height - 16.1 * $unit, 'Tg. '.$label['size'], $this->bold, 9, null, $width),
            $this->text($left, $fullTop, $full, $this->regular, $size * $unit),
            fn () => $this->canvas->line($left * self::POINTS, $strike, $left * self::POINTS + $fullWidth, $strike, [0, 0, 0], 0.7 * $unit),
            $this->line($left, $this->height - 10.1 * $unit, Money::format($price->cents), $this->bold, 13.5, null, $width),
            // Come taglia e prezzo: si rimpicciolisce, ma non si taglia.
            ...($lowest === null ? [] : [$this->line(
                $left,
                $this->height - 3.3 * $unit,
                ($lowest->since === null ? 'Minimo 30 gg prima: ' : "Minimo dal {$lowest->since->format('d/m')}: ").Money::format($lowest->cents),
                $this->regular,
                5.5,
                null,
                $width,
            )]),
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
     * Il lato di un modulo in millimetri: 5 puntini su 50 × 30 mm, mai meno di 3.
     */
    private function moduleSize(): float
    {
        return max(3, (int) floor(round(5 * $this->scale, 3))) * self::DOT;
    }
}
