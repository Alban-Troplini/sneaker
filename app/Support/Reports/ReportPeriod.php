<?php

namespace App\Support\Reports;

use App\Enums\ReportPeriodKind;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Il periodo di un report, letto dall'indirizzo, e quello con cui si confronta.
 *
 * Il confronto è con il periodo uguale di prima: un giorno con lo stesso giorno
 * della settimana scorsa, perché un sabato non somiglia a un venerdì; settimana,
 * mese e anno con quelli prima; le date a scelta con altrettanti giorni subito
 * prima. Se il periodo di adesso non è finito, anche l'altro si ferma allo stesso
 * punto: lo stesso giorno e la stessa ora.
 */
readonly class ReportPeriod
{
    private function __construct(
        public ReportPeriodKind $kind,
        public DateRange $range,
        /** Vuoto se il periodo non è ancora cominciato. */
        public ?DateRange $previous,
        private CarbonImmutable $now,
    ) {}

    /**
     * Un indirizzo scritto male non dà un errore: vale oggi, e la pagina lo mostra.
     */
    public static function fromRequest(Request $request): self
    {
        $kind = $request->query('periodo');
        $kind = is_string($kind) ? ReportPeriodKind::tryFrom($kind) : null;

        if ($kind === ReportPeriodKind::Dates) {
            $first = self::day($request->query('dal')) ?? self::day($request->query('al'));
            $last = self::day($request->query('al')) ?? $first;

            return $first === null || $last === null ? self::of(ReportPeriodKind::Today) : self::between($first, $last);
        }

        return self::of($kind ?? ReportPeriodKind::Today);
    }

    public static function of(ReportPeriodKind $kind): self
    {
        $today = now()->toImmutable()->startOfDay();

        return self::make($kind, match ($kind) {
            ReportPeriodKind::Today, ReportPeriodKind::Dates => DateRange::days($today, $today),
            ReportPeriodKind::Yesterday => DateRange::days($today->subDay(), $today->subDay()),
            ReportPeriodKind::Week => DateRange::days($today->startOfWeek(CarbonImmutable::MONDAY), $today->endOfWeek(CarbonImmutable::SUNDAY)),
            ReportPeriodKind::Month => DateRange::days($today->startOfMonth(), $today->endOfMonth()),
            ReportPeriodKind::Year => DateRange::days($today->startOfYear(), $today->endOfYear()),
        });
    }

    /** Con le date invertite vale lo stesso periodo. */
    public static function between(CarbonImmutable $first, CarbonImmutable $last): self
    {
        return self::make(ReportPeriodKind::Dates, $first <= $last ? DateRange::days($first, $last) : DateRange::days($last, $first));
    }

    /** Il periodo comprende ancora momenti che devono arrivare. */
    public function isRunning(): bool
    {
        return $this->range->to > $this->now;
    }

    /**
     * Ciò che serve per riaprire la stessa pagina.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return $this->kind === ReportPeriodKind::Dates
            ? ['periodo' => $this->kind->value, 'dal' => $this->range->from->toDateString(), 'al' => $this->range->lastDay()->toDateString()]
            : ['periodo' => $this->kind->value];
    }

    /**
     * @return array{kind: string, from: string, to: string, label: string, previous_label: string|null, running: bool}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'from' => $this->range->from->toDateString(),
            'to' => $this->range->lastDay()->toDateString(),
            'label' => self::describe($this->range),
            'previous_label' => $this->previous === null ? null : self::describe($this->previous),
            'running' => $this->isRunning(),
        ];
    }

    /** Per il nome di un file: "2026-12-01_2026-12-24", o un giorno solo. */
    public function fileName(): string
    {
        return implode('_', array_unique([$this->range->from->toDateString(), $this->range->lastDay()->toDateString()]));
    }

    private static function make(ReportPeriodKind $kind, DateRange $range): self
    {
        $now = now()->toImmutable();

        return new self($kind, $range, self::before($kind, $range, $now), $now);
    }

    private static function before(ReportPeriodKind $kind, DateRange $range, CarbonImmutable $now): ?DateRange
    {
        if ($range->from > $now) {
            return null;
        }

        $from = match ($kind) {
            ReportPeriodKind::Today, ReportPeriodKind::Yesterday, ReportPeriodKind::Week => $range->from->subWeek(),
            ReportPeriodKind::Month => $range->from->subMonthNoOverflow(),
            ReportPeriodKind::Year => $range->from->subYearNoOverflow(),
            ReportPeriodKind::Dates => $range->from->subDays($range->countDays()),
        };
        $to = match ($kind) {
            ReportPeriodKind::Today, ReportPeriodKind::Yesterday => $from->addDay(),
            default => $range->from,
        };

        if ($range->to <= $now) {
            return new DateRange($from, $to);
        }

        // Il 31 marzo a febbraio non c'è: lì il confronto è con tutto il mese.
        $sameDay = $kind === ReportPeriodKind::Year
            ? $now->subYearNoOverflow()
            : $from->addDays((int) round($range->from->diffInDays($now->startOfDay())))->setTimeFrom($now);

        return new DateRange($from, $sameDay < $to ? $sameDay : $to);
    }

    /** "mercoledì 23/12/2026 fino alle 09:42", oppure "dal 01/11/2026 al 30/11/2026". */
    private static function describe(DateRange $range): string
    {
        $whole = $range->to->equalTo($range->to->startOfDay());
        $first = $range->from;
        $last = $range->lastDay();

        if ($first->isSameDay($last)) {
            $day = $first->translatedFormat('l d/m/Y');

            return $whole ? $day : __(':day fino alle :time', ['day' => $day, 'time' => $range->to->format('H:i')]);
        }

        $dates = ['from' => $first->format('d/m/Y'), 'to' => $last->format('d/m/Y')];

        return $whole
            ? __('dal :from al :to', $dates)
            : __('dal :from al :to alle :time', [...$dates, 'time' => $range->to->format('H:i')]);
    }

    private static function day(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? CarbonImmutable::parse($value)->startOfDay() : null;
    }
}
