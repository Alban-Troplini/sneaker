<?php

namespace App\Support\Reports;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Una tabella che Excel in italiano apre con un doppio clic: punto e virgola tra
 * le colonne, virgola nei decimali e il segno iniziale che dice che è UTF-8,
 * senza il quale le lettere accentate si rovinano.
 */
class CsvTable
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|null>>  $rows  gli importi già passati da `euros`
     */
    public static function download(string $name, array $headers, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fwrite($output, "\u{FEFF}");

            foreach ([$headers, ...$rows] as $row) {
                fputcsv($output, array_map(self::cell(...), $row), ';', '"', '', "\r\n");
            }

            fclose($output);
        }, "{$name}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** 124990 → "1249,90": senza punto delle migliaia né simbolo, così Excel fa i conti. */
    public static function euros(?int $cents): ?string
    {
        return $cents === null ? null : number_format($cents / 100, 2, ',', '');
    }

    /** 143 → "14,3" */
    public static function tenths(?int $tenths): ?string
    {
        return $tenths === null ? null : number_format($tenths / 10, 1, ',', '');
    }

    /**
     * Un nome che comincia con "=" o simili per Excel sarebbe una formula da
     * eseguire: con l'apostrofo davanti resta un testo. I numeri negativi no.
     */
    private static function cell(string|int|null $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 && preg_match('/^-\d+(,\d+)?$/', $text) !== 1 ? "'{$text}" : $text;
    }
}
