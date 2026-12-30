<?php

namespace App\Support\Reports;

use Carbon\CarbonImmutable;

/**
 * Il periodo diviso in pezzi da mostrare: le ore di un giorno, i giorni fino a un
 * mese, i mesi oltre. Il totale è la somma dei pezzi, quindi coincidono sempre.
 */
readonly class Timeline
{
    private const MAX_DAYS = 31;

    /**
     * @param  'ora'|'giorno'|'mese'  $unit
     * @param  array<string, Figures>  $figures  in ordine, con i pezzi vuoti
     */
    private function __construct(public string $unit, public array $figures) {}

    public static function of(SalesReport $report, DateRange $range, ?int $sellerId = null): self
    {
        $days = $range->countDays();
        [$unit, $length] = match (true) {
            $days === 1 => ['ora', 13],
            $days <= self::MAX_DAYS => ['giorno', 10],
            default => ['mese', 7],
        };

        return new self($unit, self::fill($report->byMoment($range, $length, $sellerId), $unit, $range));
    }

    public function total(): Figures
    {
        return Figures::sum($this->figures);
    }

    /** "10:00–11:00", "mer 30/12", "dicembre 2026". */
    public function label(string $key): string
    {
        return match ($this->unit) {
            'ora' => substr($key, 11, 2).':00–'.str_pad((string) ((int) substr($key, 11, 2) + 1), 2, '0', STR_PAD_LEFT).':00',
            'giorno' => CarbonImmutable::parse($key)->translatedFormat('D d/m'),
            'mese' => CarbonImmutable::parse("{$key}-01")->translatedFormat('F Y'),
        };
    }

    /** Come `label`, ma i giorni sono date che Excel riconosce. */
    public function csvLabel(string $key): string
    {
        return $this->unit === 'giorno' ? CarbonImmutable::parse($key)->format('d/m/Y') : $this->label($key);
    }

    /**
     * Un giorno senza vendite si vede, a zero. Ore e mesi vuoti si mostrano solo
     * in mezzo agli altri, i giorni solo fino a oggi.
     *
     * @param  array<string, Figures>  $figures
     * @return array<string, Figures>
     */
    private static function fill(array $figures, string $unit, DateRange $range): array
    {
        if ($unit === 'giorno') {
            $first = $range->from;
            $last = $range->lastDay()->min(now());
        } elseif ($figures === []) {
            return [];
        } else {
            $moment = fn (string $key) => CarbonImmutable::parse($unit === 'ora' ? "{$key}:00:00" : "{$key}-01");
            $first = $moment((string) array_key_first($figures));
            $last = $moment((string) array_key_last($figures));
        }

        $filled = [];
        $format = ['ora' => 'Y-m-d H', 'giorno' => 'Y-m-d', 'mese' => 'Y-m'][$unit];

        for ($moment = $first; $moment <= $last; $moment = match ($unit) {
            'ora' => $moment->addHour(),
            'giorno' => $moment->addDay(),
            default => $moment->addMonthNoOverflow(),
        }) {
            // L'ora che in ottobre si ripete è una riga sola: nel database le due sono uguali.
            $key = $moment->format($format);
            $filled[$key] = $figures[$key] ?? new Figures;
        }

        // Una vendita con l'orologio del server spostato non deve sparire dal totale.
        $filled += $figures;
        ksort($filled);

        return $filled;
    }
}
