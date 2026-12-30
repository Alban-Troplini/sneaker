<?php

namespace Tests\Feature\Reports;

use App\Enums\ReportPeriodKind;
use App\Support\Reports\DateRange;
use App\Support\Reports\ReportPeriod;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportPeriodTest extends TestCase
{
    #[DataProvider('periods')]
    public function test_periods_and_what_they_are_compared_with(string $now, string $query, string $range, ?string $previous)
    {
        $this->travelTo($now);
        parse_str($query, $parameters);
        $period = ReportPeriod::fromRequest(Request::create('/report', 'GET', $parameters));

        $this->assertSame($range, $this->write($period->range));
        $this->assertSame($previous, $period->previous === null ? null : $this->write($period->previous));
        // L'indirizzo riapre lo stesso periodo.
        $this->assertEquals($period, ReportPeriod::fromRequest(Request::create('/report', 'GET', $period->query())));
    }

    private function write(DateRange $range): string
    {
        return "{$range->from->format('Y-m-d H:i')} → {$range->to->format('Y-m-d H:i')}";
    }

    /** @return array<string, array{string, string, string, string|null}> */
    public static function periods(): array
    {
        return [
            'oggi, con lo stesso giorno della settimana scorsa' => ['2027-01-13 15:20:00', 'periodo=oggi', '2027-01-13 00:00 → 2027-01-14 00:00', '2027-01-06 00:00 → 2027-01-06 15:20'],
            'ieri è finito' => ['2027-01-13 15:20:00', 'periodo=ieri', '2027-01-12 00:00 → 2027-01-13 00:00', '2027-01-05 00:00 → 2027-01-06 00:00'],
            'la settimana comincia lunedì' => ['2027-01-13 15:20:00', 'periodo=settimana', '2027-01-11 00:00 → 2027-01-18 00:00', '2027-01-04 00:00 → 2027-01-06 15:20'],
            'domenica è ancora la stessa settimana' => ['2027-01-17 09:00:00', 'periodo=settimana', '2027-01-11 00:00 → 2027-01-18 00:00', '2027-01-04 00:00 → 2027-01-10 09:00'],
            'mese' => ['2027-01-13 15:20:00', 'periodo=mese', '2027-01-01 00:00 → 2027-02-01 00:00', '2026-12-01 00:00 → 2026-12-13 15:20'],
            'il 31 marzo non c\'è a febbraio' => ['2027-03-31 15:20:00', 'periodo=mese', '2027-03-01 00:00 → 2027-04-01 00:00', '2027-02-01 00:00 → 2027-03-01 00:00'],
            'anno, con il 29 febbraio' => ['2028-02-29 10:00:00', 'periodo=anno', '2028-01-01 00:00 → 2029-01-01 00:00', '2027-01-01 00:00 → 2027-02-28 10:00'],
            'date finite, con i giorni subito prima' => ['2027-01-13 15:20:00', 'periodo=date&dal=2027-01-05&al=2027-01-07', '2027-01-05 00:00 → 2027-01-08 00:00', '2027-01-02 00:00 → 2027-01-05 00:00'],
            'date fino a oggi' => ['2027-01-13 15:20:00', 'periodo=date&dal=2027-01-12&al=2027-01-13', '2027-01-12 00:00 → 2027-01-14 00:00', '2027-01-10 00:00 → 2027-01-11 15:20'],
            'date invertite' => ['2027-01-13 15:20:00', 'periodo=date&dal=2027-01-07&al=2027-01-05', '2027-01-05 00:00 → 2027-01-08 00:00', '2027-01-02 00:00 → 2027-01-05 00:00'],
            'un giorno solo' => ['2027-01-13 15:20:00', 'periodo=date&dal=2027-01-07', '2027-01-07 00:00 → 2027-01-08 00:00', '2027-01-06 00:00 → 2027-01-07 00:00'],
            'nel futuro non c\'è confronto' => ['2027-01-13 15:20:00', 'periodo=date&dal=2027-02-01&al=2027-02-02', '2027-02-01 00:00 → 2027-02-03 00:00', null],
            'a cavallo dell\'ora legale' => ['2027-03-29 09:00:00', 'periodo=date&dal=2027-03-27&al=2027-03-28', '2027-03-27 00:00 → 2027-03-29 00:00', '2027-03-25 00:00 → 2027-03-27 00:00'],
            'il giorno dell\'ora solare' => ['2027-10-31 18:00:00', 'periodo=mese', '2027-10-01 00:00 → 2027-11-01 00:00', '2027-09-01 00:00 → 2027-10-01 00:00'],
        ];
    }

    public function test_the_label_is_written_in_italian()
    {
        $this->travelTo('2027-01-13 15:20:00');

        $this->assertSame('mercoledì 13/01/2027', ReportPeriod::of(ReportPeriodKind::Today)->toArray()['label']);
        $this->assertSame('dal 04/01/2027 al 06/01/2027 alle 15:20', ReportPeriod::of(ReportPeriodKind::Week)->toArray()['previous_label']);
    }
}
