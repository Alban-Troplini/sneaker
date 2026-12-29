<?php

namespace App\Support;

use App\Models\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Una fattura o una nota di credito in A4, su quante pagine servono. Legge solo i dati salvati con la
 * fattura: ristampata tra un anno è identica.
 */
class InvoicePdf
{
    /** Un modulo del QR in millimetri, come sulla ricevuta. */
    private const MODULE = 1;

    public function __construct(private Invoice $invoice) {}

    public function output(): string
    {
        $dompdf = new Dompdf((new Options)
            // Di base scriverebbe dentro `vendor`.
            ->setFontCache(storage_path('framework/cache'))
            ->setIsFontSubsettingEnabled(true)
            ->setDefaultFont('DejaVu Sans'));
        $dompdf->setPaper('A4');
        $dompdf->loadHtml(view('pdf.invoice', [
            'invoice' => $this->invoice,
            'company' => $this->invoice->company(),
            'customer' => $this->invoice->customer(),
            'totals' => $this->invoice->totals_data,
            'qr' => $this->qr($this->invoice->totals_data['sale']['code']),
        ])->render());
        $dompdf->render();

        // Il numero delle pagine si conosce solo alla fine.
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('DejaVu Sans');
        $text = "{$this->invoice->title()} · Pagina {PAGE_NUM} di {PAGE_COUNT}";
        $width = $metrics->getTextWidth("{$this->invoice->title()} · Pagina 10 di 10", $font, 8);
        $canvas = $dompdf->getCanvas();
        $millimetre = 72 / 25.4;
        $canvas->page_text($canvas->get_width() - 16 * $millimetre - $width, $canvas->get_height() - 21 * $millimetre, $text, $font, 8, [0.2, 0.2, 0.2]);

        return $dompdf->output();
    }

    /**
     * @return array{src: string, side: int} il QR come immagine vettoriale, senza bordo
     */
    private function qr(string $code): array
    {
        $modules = QrCode::modules($code);
        $side = count($modules);
        $squares = '';

        foreach ($modules as $y => $row) {
            foreach ($row as $x => $black) {
                // Un filo di sovrapposizione: altrimenti tra i moduli si vedono righe bianche.
                $squares .= $black ? "<rect x='{$x}' y='{$y}' width='1.02' height='1.02'/>" : '';
            }
        }

        return [
            'src' => 'data:image/svg+xml;base64,'.base64_encode("<svg xmlns='http://www.w3.org/2000/svg' width='{$side}' height='{$side}' viewBox='0 0 {$side} {$side}'>{$squares}</svg>"),
            'side' => $side * self::MODULE,
        ];
    }
}
