<?php

namespace App\Support\Reports;

use App\Models\RegisterSession;
use App\Support\SessionTotals;

/**
 * Confronta i totali di un periodo con le chiusure di cassa, al centesimo.
 *
 * Il report conta il giorno, la chiusura tutto ciò che è passato da
 * un'apertura. Una cassa rimasta aperta oltre la mezzanotte sta quindi in due
 * giorni: qui la parte degli altri giorni si vede a parte, e
 * report + altri giorni deve dare SessionTotals. Una cassa ancora aperta si
 * confronta con quello che contiene adesso.
 *
 * Per ogni cassa si controlla anche che i documenti valgano quanto i loro
 * pagamenti e che gli attesi scritti alla chiusura siano ancora quelli.
 */
class ClosingCheck
{
    private const AMOUNTS = [
        'taken_cash' => 'Vendite in contanti',
        'taken_card' => 'Vendite con carta',
        'refunded_cash' => 'Rimborsi in contanti',
        'refunded_card' => 'Rimborsi su carta',
    ];

    public function __construct(private SalesReport $report) {}

    /**
     * @param  Figures  $total  i totali che mostra la pagina
     * @return array<string, mixed>
     */
    public function of(DateRange $range, Figures $total): array
    {
        $inside = $this->report->bySession($range);
        $sessions = RegisterSession::query()
            ->with('register')
            ->where(fn ($query) => $query
                ->where('opened_at', '<', $range->to)
                ->where(fn ($query) => $query->whereNull('closed_at')->orWhere('closed_at', '>=', $range->from)))
            // Anche una cassa che per le date non c'entrerebbe, se nel periodo ha incassato.
            ->when($inside !== [], fn ($query) => $query->orWhereIn('id', array_keys($inside)))
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get();
        $closings = SessionTotals::of($sessions->modelKeys());

        $across = $sessions->filter(fn (RegisterSession $session) => ! $range->contains($session->opened_at) || ! $range->contains($session->closed_at ?? now()->toImmutable()));
        $always = $across->isEmpty() ? [] : $this->report->bySession(null, array_values($across->modelKeys()));

        $elsewhere = array_fill_keys(array_keys(self::AMOUNTS), 0);
        $recorded = $elsewhere;
        $rows = [];

        foreach ($sessions as $session) {
            $here = $inside[$session->id] ?? new Figures;
            $all = $always[$session->id] ?? $here;
            $closing = $closings[$session->id];
            $closed = [
                'taken_cash' => $closing['sales']['contanti'],
                'taken_card' => $closing['sales']['carta'],
                'refunded_cash' => $closing['refunds']['contanti'],
                'refunded_card' => $closing['refunds']['carta'],
            ];
            $own = self::amounts($all);

            foreach (self::amounts($here) as $key => $cents) {
                $elsewhere[$key] += $own[$key] - $cents;
                $recorded[$key] += $closed[$key];
            }

            $isAcross = $across->contains('id', $session->id);
            $problems = $this->problems($session, $all, $own, $closed, $closing['exchanged_cents']);

            // Una cassa chiusa, tutta nel periodo e che torna non ha niente da dire.
            if ($problems !== [] || $isAcross || $session->closed_at === null) {
                $rows[] = [
                    'id' => $session->id,
                    'register' => $session->register->name,
                    'opened_at' => $session->opened_at->toIso8601String(),
                    'closed_at' => $session->closed_at?->toIso8601String(),
                    'across' => $isAcross,
                    'here_cents' => $here->takenCents() - $here->refundedCents(),
                    'elsewhere_cents' => $all->takenCents() - $all->refundedCents() - $here->takenCents() + $here->refundedCents(),
                    'problems' => $problems,
                ];
            }
        }

        $amounts = [];

        foreach (self::amounts($total) as $key => $cents) {
            $amounts[] = [
                'label' => self::AMOUNTS[$key],
                'report_cents' => $cents,
                'elsewhere_cents' => $elsewhere[$key],
                'closings_cents' => $recorded[$key],
                'difference_cents' => $cents + $elsewhere[$key] - $recorded[$key],
            ];
        }

        return [
            'matches' => array_filter($amounts, fn (array $row) => $row['difference_cents'] !== 0) === []
                && array_filter($rows, fn (array $row) => $row['problems'] !== []) === []
                && $total->netCents() === $total->takenCents() - $total->refundedCents(),
            'sessions' => $sessions->count(),
            'open' => $sessions->whereNull('closed_at')->count(),
            'amounts' => $amounts,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, int>  $own
     * @param  array<string, int>  $closed
     * @return list<string> cosa non torna, con i due importi
     */
    private function problems(RegisterSession $session, Figures $all, array $own, array $closed, int $exchanged): array
    {
        $cash = $session->opening_cents + $closed['taken_cash'] - $closed['refunded_cash'];
        $checks = [
            ...array_map(fn (string $key) => [self::AMOUNTS[$key], $own[$key], $closed[$key]], array_keys(self::AMOUNTS)),
            ['Parte dei cambi coperta dai resi', $all->exchangedCents, $exchanged],
            ['Valore delle vendite e loro pagamenti', $all->soldCents, $all->takenCents() + $all->exchangedCents],
            ['Valore dei resi e loro rimborsi', $all->returnedCents, $all->refundedCents() + $all->returnedAsPaymentCents],
            ...($session->closed_at === null ? [] : [['Contanti attesi scritti alla chiusura', $cash, (int) $session->expected_cents]]),
        ];

        return array_values(array_map(
            fn (array $check) => "{$check[0]}: {$this->euros($check[1])} contro {$this->euros($check[2])}",
            array_filter($checks, fn (array $check) => $check[1] !== $check[2]),
        ));
    }

    /**
     * @return array{taken_cash: int, taken_card: int, refunded_cash: int, refunded_card: int}
     */
    private static function amounts(Figures $figures): array
    {
        return [
            'taken_cash' => $figures->taken['contanti'],
            'taken_card' => $figures->taken['carta'],
            'refunded_cash' => $figures->refunded['contanti'],
            'refunded_card' => $figures->refunded['carta'],
        ];
    }

    private function euros(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.').' €';
    }
}
