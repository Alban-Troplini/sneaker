<?php

namespace Tests\Concerns;

use App\Enums\MarginView;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Models\Variant;
use App\Services\RegisterSessionService;
use App\Support\Reports\ClosingCheck;
use App\Support\Reports\DateRange;
use App\Support\Reports\Figures;
use App\Support\Reports\MarginReport;
use App\Support\Reports\SalesReport;
use App\Support\Reports\Timeline;
use App\Support\SessionTotals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Report nei test: come si chiedono, e i conti rifatti in un altro modo. Va usato
 * insieme a UsesTill.
 */
trait MakesReports
{
    protected function range(string $first, ?string $last = null): DateRange
    {
        return DateRange::days(CarbonImmutable::parse($first), CarbonImmutable::parse($last ?? $first));
    }

    protected function figures(string $first, ?string $last = null, ?User $seller = null): Figures
    {
        return app(SalesReport::class)->total($this->range($first, $last), $seller?->id);
    }

    /** Chiude la cassa contando i contanti giusti, più la differenza. */
    protected function closeTill(RegisterSession $session, User $user, int $difference = 0): RegisterSession
    {
        $sessions = app(RegisterSessionService::class);
        $expected = $sessions->expectedCents($session);

        // Con molti rimborsi gli attesi possono andare sotto zero, i contanti contati mai.
        return $sessions->close($session, max(0, $expected + $difference), $expected, $user);
    }

    /** Il costo medio di un articolo, come dopo un carico. */
    protected function setCost(Variant $variant, string $euros): void
    {
        DB::table('variants')->where('id', $variant->id)->update(['avg_cost' => $euros]);
    }

    /**
     * I conti che devono tornare per ogni periodo: con le chiusure, con i
     * documenti sommati uno a uno, e tra le pagine.
     */
    protected function assertReportMatches(DateRange $range): Figures
    {
        $report = app(SalesReport::class);
        $timeline = Timeline::of($report, $range);
        $total = $timeline->total();

        $check = app(ClosingCheck::class)->of($range, $total);
        $this->assertTrue($check['matches'], (string) json_encode($check));

        // I documenti, letti senza passare dal report. Un cambio è tutto nel momento della nuova vendita.
        $sales = Sale::query()->with('payments')->get()->filter(fn (Sale $sale) => $range->contains($sale->sold_at));
        $returns = SaleReturn::query()->with(['payments', 'exchangeSale'])->get()
            ->filter(fn (SaleReturn $return) => $range->contains($return->exchangeSale->sold_at ?? $return->returned_at));
        $money = $sales->concat($returns)->flatMap->payments->where('exchanged', false);
        $this->assertSame((int) $sales->sum('total_cents') - (int) $returns->sum('total_cents'), $total->netCents());
        $this->assertSame((int) $money->sum('amount_cents'), $total->netCents());
        $this->assertSame((int) $money->where('amount_cents', '>', 0)->sum('amount_cents'), $total->takenCents());
        $this->assertSame([$sales->count(), $returns->count()], [$total->sales, $total->returns]);

        $this->assertEquals($total->toArray(), $report->total($range)->toArray());
        $this->assertEquals($total->toArray(), Figures::sum($report->bySeller($range))->toArray());

        foreach (MarginView::cases() as $view) {
            ['rows' => $rows, 'total' => $margins] = app(MarginReport::class)->of($range, $view);
            $this->assertSame($total->netCents(), $margins->grossCents);
            $this->assertSame($margins->revenueCents - $margins->costCents, array_sum(array_map(fn (array $row) => $row['figures']->marginCents(), $rows)));
        }

        return $total;
    }

    /** Se nel periodo le casse sono tutte chiuse e intere, i totali sono proprio la somma delle chiusure. */
    protected function assertEqualsClosings(DateRange $range): void
    {
        $sessions = RegisterSession::query()->get();
        $this->assertTrue($sessions->every(fn (RegisterSession $session) => $session->closed_at !== null && $range->contains($session->opened_at) && $range->contains($session->closed_at)));
        $closings = collect(SessionTotals::of($sessions->modelKeys()));
        $total = app(SalesReport::class)->bySession($range);
        $figures = Figures::sum($total);

        foreach (['contanti', 'carta'] as $method) {
            $this->assertSame((int) $closings->sum("sales.{$method}"), $figures->taken[$method]);
            $this->assertSame((int) $closings->sum("refunds.{$method}"), $figures->refunded[$method]);
        }
    }
}
