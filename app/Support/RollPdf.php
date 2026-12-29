<?php

namespace App\Support;

use App\Models\Printer;
use App\Models\Variant;
use Closure;

/**
 * Un documento su carta a rotolo: la larghezza è quella della stampante,
 * l'altezza dipende da quanto c'è scritto.
 */
abstract class RollPdf extends DrawnPdf
{
    /** Le stampanti da 80 mm ne stampano circa 72. */
    private const MARGIN = 4;

    /** Lo spazio tra un importo e il testo alla sua sinistra. */
    private const GAP = 2;

    /** Un modulo del QR: 8 puntini, cioè 1 mm. */
    private const MODULE = 8 * self::DOT;

    private float $width;

    /** Dove comincia la prossima riga. */
    private float $y = self::MARGIN;

    /** @var list<Closure(): void> si disegna alla fine, quando si conosce l'altezza */
    private array $draw = [];

    public function __construct(Printer $printer)
    {
        parent::__construct();
        $this->width = $printer->paper_width_mm;
    }

    public function output(): string
    {
        $this->paper($this->width, $this->y + self::MARGIN);
        array_walk($this->draw, fn (Closure $step) => $step());

        return $this->canvas->output();
    }

    /**
     * Chi vende, con i dati che ci sono: la ricevuta si stampa anche senza.
     */
    protected function heading(InvoiceCompany $company): void
    {
        $rows = array_filter([
            $company->address,
            $company->place(),
            $company->vat_number ? "P. IVA {$company->vat_number}" : null,
            $company->tax_code && $company->tax_code !== $company->vat_number ? "C.F. {$company->tax_code}" : null,
            $company->phone ? "Tel. {$company->phone}" : null,
            $company->email,
        ]);

        if ($company->name !== null) {
            $this->middle($company->name, $this->bold, 11);
        }

        foreach ($rows as $row) {
            $this->middle($row, $this->regular, 8);
        }

        if ($rows !== [] || $company->name !== null) {
            $this->rule();
        }
    }

    /**
     * Un articolo: nome, colore e taglia, pezzi e importo.
     */
    protected function article(Variant $variant, int $qty, int $unitCents, bool $first): void
    {
        $this->articleName($variant, $first);
        $this->pair("{$qty} × ".Money::format($unitCents), Money::format($qty * $unitCents));
    }

    /**
     * Un articolo venduto in promozione: prezzo pieno, sconto e prezzo pagato.
     */
    protected function discountedArticle(Variant $variant, int $qty, int $listCents, int $unitCents, string $promotion, bool $first): void
    {
        $this->articleName($variant, $first);
        $this->pair("Prezzo pieno {$qty} × ".Money::format($listCents), Money::format($qty * $listCents));
        $this->pair("Sconto {$promotion}", '−'.Money::format($qty * ($listCents - $unitCents)));
        $this->pair("Prezzo pagato {$qty} × ".Money::format($unitCents), Money::format($qty * $unitCents));
    }

    private function articleName(Variant $variant, bool $first): void
    {
        ['name' => $name, 'brand' => $brand, 'color' => $color, 'size' => $size] = $variant->label();

        $this->y += $first ? 0 : 1.5;
        $this->left("{$brand} {$name}", $this->bold);
        $this->left("{$color}, taglia {$size}");
    }

    /**
     * Come `center`, ma va a capo se serve.
     */
    private function middle(string $text, string $font, float $size): void
    {
        foreach ($this->rows($text, $font, $size, $this->width - 2 * self::MARGIN) as $row) {
            $this->center($row, $font, $size);
        }
    }

    protected function center(string $text, string $font, float $size): void
    {
        $this->draw[] = $this->text(($this->width - $this->textWidth($text, $font, $size)) / 2, $this->y, $text, $font, $size);
        $this->advance($size);
    }

    /**
     * Un testo che va a capo quante volte serve.
     */
    protected function left(string $text, ?string $font = null): void
    {
        $this->pair($text, '', $font);
    }

    /**
     * Un testo a sinistra e un importo a destra, sull'ultima riga del testo.
     */
    protected function pair(string $left, string $right, ?string $font = null, float $size = 9): void
    {
        $font ??= $this->regular;
        $amount = $this->textWidth($right, $font, $size);
        $room = $this->width - 2 * self::MARGIN - ($right === '' ? 0 : $amount + self::GAP);
        $lines = $this->rows($left, $font, $size, $room);

        foreach ($lines as $index => $line) {
            $this->draw[] = $this->text(self::MARGIN, $this->y, $line, $font, $size);

            if ($right !== '' && $index === count($lines) - 1) {
                $this->draw[] = $this->text($this->width - self::MARGIN - $amount, $this->y, $right, $font, $size);
            }

            $this->advance($size);
        }
    }

    /**
     * Come `wrap`, ma divide anche una parola più larga della carta.
     *
     * @return non-empty-list<string>
     */
    private function rows(string $text, string $font, float $size, float $width): array
    {
        $rows = [];

        foreach ($this->wrap($text, $font, $size, $width) as $line) {
            $row = '';

            foreach (mb_str_split($line) as $letter) {
                if ($row !== '' && $this->textWidth($row.$letter, $font, $size) > $width) {
                    $rows[] = $row;
                    $row = '';
                }

                $row .= $letter;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    protected function rule(): void
    {
        $y = ($this->y + 1.5) * self::POINTS;
        $this->draw[] = fn () => $this->canvas->line(self::MARGIN * self::POINTS, $y, ($this->width - self::MARGIN) * self::POINTS, $y, [0, 0, 0], 0.6, [2, 2]);
        $this->y += 3;
    }

    protected function qr(string $code): void
    {
        $modules = QrCode::modules($code);
        $side = count($modules) * self::MODULE;
        // Sopra c'è solo una linea: lo spazio bianco richiesto dal QR va lasciato qui.
        $this->y += QrCode::MARGIN * self::MODULE - 1.5;
        $this->draw[] = $this->squares(($this->width - $side) / 2, $this->y, $modules, self::MODULE);
        $this->y += $side + QrCode::MARGIN * self::MODULE;
    }

    private function advance(float $size): void
    {
        $this->y += $size * 1.3 / self::POINTS;
    }
}
