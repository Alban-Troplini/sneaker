<?php

namespace Tests\Concerns;

use App\Models\PrintJob;
use App\Support\ShopSettings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Una cartella di stampa vera, vuota per ogni test, e la lettura dei PDF.
 */
trait UsesPrintFolder
{
    protected string $folder;

    protected function setUpUsesPrintFolder(): void
    {
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'scontrini-'.Str::lower(Str::random(10));
        File::makeDirectory($this->folder);
        app(ShopSettings::class)->setPrintFolder($this->folder);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->folder));
    }

    protected function printPath(PrintJob $job, string $child = ''): string
    {
        return implode(DIRECTORY_SEPARATOR, array_filter([$this->folder, $child, $job->file_name]));
    }

    /** Ciò che fa il servizio di stampa quando ha finito con un file. */
    protected function moveTo(string $child, PrintJob $job): void
    {
        File::move($this->printPath($job), $this->printPath($job, $child));
    }

    /**
     * I PDF pronti per il servizio di stampa.
     *
     * @return list<string>
     */
    protected function waitingFiles(): array
    {
        return array_map(basename(...), File::glob($this->folder.DIRECTORY_SEPARATOR.'*'.'.pdf'));
    }

    /**
     * Le pagine di un PDF: misure in millimetri e istruzioni di disegno.
     *
     * @return list<array{width: float, height: float, content: string}>
     */
    protected function pages(string $pdf): array
    {
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringEndsWith('%%EOF', rtrim($pdf));
        $box = '/\/MediaBox \[0\.000 0\.000 ([\d.]+) ([\d.]+)\]/';
        $this->assertSame(1, preg_match($box, $pdf, $size));

        preg_match_all('/^(\d+) 0 obj\n<< \/Type \/Page\n.*?\/Contents (\d+) 0 R/ms', $pdf, $pages);

        return array_map(function (string $id) use ($pdf, $size): array {
            $this->assertSame(1, preg_match('/^'.$id.' 0 obj\n<<.*?>>\nstream\n(.*?)\nendstream/ms', $pdf, $stream));

            return [
                'width' => round((float) $size[1] * 25.4 / 72, 1),
                'height' => round((float) $size[2] * 25.4 / 72, 1),
                'content' => (string) gzuncompress($stream[1]),
            ];
        }, $pages[2]);
    }

    protected function assertPageSees(string $text, string $content): void
    {
        $this->assertStringContainsString($this->pdfText($text), $content, "Nella pagina manca \"{$text}\".");
    }

    protected function assertPageDoesntSee(string $text, string $content): void
    {
        $this->assertStringNotContainsString($this->pdfText($text), $content, "Nella pagina c'è \"{$text}\".");
    }

    /** Nei PDF i testi sono in UTF-16. */
    private function pdfText(string $text): string
    {
        return addcslashes(mb_convert_encoding($text, 'UTF-16BE'), '()\\');
    }
}
