<?php

namespace Tests\Feature\Reports;

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use App\Support\Reports\ClosingCheck;
use App\Support\Reports\SalesReport;
use App\Support\Reports\Timeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\MakesReports;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class ReportTotalsTest extends TestCase
{
    use ChecksStock, MakesReports, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $admin;

    private User $giulia;

    private Register $one;

    private Register $two;

    private RegisterSession $session;

    private Variant $shoe;

    private Variant $boot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 10:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->giulia = User::factory()->create(['name' => 'Giulia']);
        [$this->one, $this->two] = Register::query()->orderBy('id')->get()->all();
        $this->shoe = $this->article('Runner', 8000);
        $this->boot = $this->article('Stivale', 10000);
        $this->session = $this->openTill($this->one, $this->giulia);
        $this->actingAs($this->giulia);
    }

    private function article(string $name, int $cents): Variant
    {
        $variant = Variant::factory()->for(Product::factory()->create(['name' => $name, 'base_price_cents' => $cents]))->create();
        $this->addStock($variant, Location::ofType(LocationType::Shop), 50);

        return $variant;
    }

    /** @param  array<string, mixed>  $changes */
    private function sale(Variant $variant, int $qty = 1, array $changes = [], ?Register $register = null): Sale
    {
        $this->fill($register ?? $this->one, $variant, $qty);

        return $this->sellCart($register ?? $this->one, $changes);
    }

    public function test_without_sales_everything_is_zero()
    {
        $total = $this->assertReportMatches($this->range('2027-01-12'));

        $this->assertSame(0, $total->netCents());
        $this->assertNull($total->averageReceiptCents());
        $this->actingAs($this->admin)->get(route('reports.index'))->assertInertia(fn (Assert $page) => $page
            ->where('figures.net_cents', 0)
            ->where('figures.average_receipt_cents', null)
            ->where('timeline.rows', [])
            ->where('check.matches', true)
            ->where('check.open', 1));
    }

    public function test_mixed_payment_is_split_between_cash_and_card()
    {
        $this->sale($this->shoe, 2, ['card_cents' => 10050, 'cash_received_cents' => 10000]);
        $this->closeTill($this->session, $this->giulia);

        $total = $this->assertReportMatches($this->range('2027-01-12'));
        $this->assertSame(['contanti' => 5950, 'carta' => 10050], $total->taken);
        $this->assertEqualsClosings($this->range('2027-01-12'));
    }

    public function test_a_return_counts_on_the_day_it_is_made()
    {
        $sale = $this->sale($this->shoe);
        $this->closeTill($this->session, $this->giulia);
        $this->travelTo('2027-01-14 11:00:00');
        $this->openTill($this->one, $this->giulia);
        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)]);

        $this->assertSame(8000, $this->assertReportMatches($this->range('2027-01-12'))->netCents());
        $this->assertSame(0, $this->assertReportMatches($this->range('2027-01-13'))->netCents());
        // Solo resi: incasso negativo, e le medie non ci sono.
        $only = $this->assertReportMatches($this->range('2027-01-14'));
        $this->assertSame(-8000, $only->netCents());
        $this->assertNull($only->averageReceiptCents());
        $this->assertSame(0, $this->assertReportMatches($this->range('2027-01-01', '2027-01-31'))->netCents());
    }

    public function test_an_even_exchange_brings_no_money_and_no_receipt()
    {
        $sale = $this->sale($this->shoe);
        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)], [$this->shoe->id => 1]);

        $total = $this->assertReportMatches($this->range('2027-01-12'));
        $this->assertSame([16000, 8000, 8000], [$total->soldCents, $total->returnedCents, $total->netCents()]);
        $this->assertSame([8000, 0, 8000], [$total->takenCents(), $total->refundedCents(), $total->exchangedCents]);
        $this->assertSame([2, 1, 1], [$total->sales, $total->exchanges, $total->receipts()]);
        $this->assertSame(8000, $total->averageReceiptCents());
        $this->assertSame(10, $total->piecesPerReceiptTenths());
    }

    public function test_only_the_difference_of_an_exchange_is_money()
    {
        $first = $this->sale($this->shoe);
        $this->giveBack($this->one, $first, [$this->piece($first, $this->shoe)], [$this->boot->id => 1], ['card_cents' => 500]);
        $total = $this->assertReportMatches($this->range('2027-01-12'));
        $this->assertSame([10000, 9500, 500, 0], [$total->netCents(), $total->taken['contanti'], $total->taken['carta'], $total->refundedCents()]);

        $second = $this->sale($this->boot, 1, ['card_cents' => 10000]);
        $this->giveBack($this->one, $second, [$this->piece($second, $this->boot)], [$this->shoe->id => 1], ['card_cents' => 2000]);
        $total = $this->assertReportMatches($this->range('2027-01-12'));
        $this->assertSame([18000, 20000, 2000], [$total->netCents(), $total->takenCents(), $total->refunded['carta']]);

        $this->closeTill($this->session, $this->giulia);
        $this->assertEqualsClosings($this->range('2027-01-12'));
    }

    public function test_a_register_open_across_midnight_is_split_by_day()
    {
        $this->travelTo('2027-01-12 23:50:00');
        $this->sale($this->shoe);
        $this->travelTo('2027-01-13 00:10:00');
        $this->sale($this->boot, 1, ['card_cents' => 10000]);

        // Ancora aperta, e poi chiusa: i giorni non cambiano.
        foreach ([false, true] as $closed) {
            if ($closed) {
                $this->closeTill($this->session, $this->giulia);
            }

            $this->assertSame(8000, $this->assertReportMatches($this->range('2027-01-12'))->netCents());
            $this->assertSame(10000, $this->assertReportMatches($this->range('2027-01-13'))->netCents());
        }

        $range = $this->range('2027-01-13');
        $check = app(ClosingCheck::class)->of($range, app(SalesReport::class)->byMoment($range, 10)['2027-01-13']);
        $this->assertTrue($check['rows'][0]['across']);
        $this->assertSame([10000, 8000], [$check['rows'][0]['here_cents'], $check['rows'][0]['elsewhere_cents']]);
        $this->assertSame([0, 8000, 8000, 0], array_values(array_diff_key($check['amounts'][0], ['label' => 1])));
    }

    public function test_an_exchange_saved_across_midnight_stays_in_one_day()
    {
        $sale = $this->sale($this->shoe);
        $return = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)], [$this->boot->id => 1]);
        // Il reso è stato scritto un secondo prima della nuova vendita.
        DB::table('returns')->where('id', $return->id)->update(['returned_at' => '2027-01-12 23:59:59']);
        DB::table('sales')->where('id', $return->exchange_sale_id)->update(['sold_at' => '2027-01-13 00:00:00']);
        $this->travelTo('2027-01-13 09:00:00');

        $this->assertSame(8000, $this->assertReportMatches($this->range('2027-01-12'))->netCents());
        $this->assertSame(2000, $this->assertReportMatches($this->range('2027-01-13'))->netCents());
    }

    public function test_the_days_the_clock_changes_are_complete()
    {
        // Il 31 ottobre 2027 le 2:30 vengono due volte; il 28 marzo le 2 non ci sono.
        foreach (['2027-03-28' => ['00:00:00', '01:59:59', '03:00:00', '23:59:59'], '2027-10-31' => ['00:00:00', '02:30:00', '02:30:00', '23:59:59']] as $day => $times) {
            foreach ($times as $time) {
                $sale = $this->sale($this->shoe);
                DB::table('sales')->where('id', $sale->id)->update(['sold_at' => "{$day} {$time}"]);
            }

            $this->travelTo("{$day} 23:59:59");
            $range = $this->range($day);
            $this->assertSame(32000, $this->assertReportMatches($range)->netCents());
            $hours = Timeline::of(app(SalesReport::class), $range)->figures;
            $this->assertSame(count($hours), count(array_unique(array_keys($hours))));
            $this->assertSame(0, $this->figures($range->to->toDateString())->sales);
            $this->travelTo('2027-01-12 12:00:00');
        }
    }

    public function test_a_cash_difference_does_not_change_the_takings()
    {
        $this->sale($this->shoe);
        $this->closeTill($this->session, $this->giulia, -350);

        $this->assertSame(8000, $this->assertReportMatches($this->range('2027-01-12'))->netCents());
        $this->actingAs($this->admin)->get(route('reports.anomalies'))->assertInertia(fn (Assert $page) => $page
            ->where('cash', ['closings' => 1, 'missing_cents' => 350, 'extra_cents' => 0])
            ->where('closings.0.register', $this->one->name)
            ->where('closings.0.counted_cents', 17650));
    }

    public function test_a_mismatch_is_reported_with_its_register()
    {
        $sale = $this->sale($this->shoe);
        $this->openTill($this->two, $this->admin);
        $this->sale($this->boot, register: $this->two);
        $this->closeTill($this->session, $this->giulia);
        // Un pagamento cambiato a mano nel database, che l'app rifiuterebbe.
        DB::table('payments')->where('sale_id', $sale->id)->update(['amount_cents' => 7999]);

        $this->actingAs($this->admin)->get(route('reports.index'))->assertInertia(fn (Assert $page) => $page
            ->where('check.matches', false)
            ->where('check.rows.0.register', $this->one->name)
            ->count('check.rows.0.problems', 2)
            ->where('check.rows.1.problems', []));
    }

    public function test_a_payment_moved_to_another_register_is_found()
    {
        $sale = $this->sale($this->shoe);
        $other = $this->openTill($this->two, $this->admin);
        DB::table('payments')->where('sale_id', $sale->id)->update(['register_session_id' => $other->id]);

        $range = $this->range('2027-01-12');
        $check = app(ClosingCheck::class)->of($range, $this->figuresWithMoney());
        $this->assertFalse($check['matches']);
        $this->assertCount(2, array_filter($check['rows'], fn (array $row) => $row['problems'] !== []));
    }

    private function figuresWithMoney()
    {
        return Timeline::of(app(SalesReport::class), $this->range('2027-01-12'))->total();
    }

    public function test_the_previous_period_stops_at_the_same_point()
    {
        // Martedì 5 alle 9 e alle 16; oggi è martedì 12 alle 10.
        foreach (['2027-01-05 09:00:00', '2027-01-05 16:00:00'] as $moment) {
            DB::table('sales')->where('id', $this->sale($this->shoe)->id)->update(['sold_at' => $moment]);
        }

        $this->actingAs($this->admin);
        $this->get(route('reports.index'))->assertInertia(fn (Assert $page) => $page
            ->where('previous.net_cents', 8000)
            ->where('period.previous_label', 'martedì 05/01/2027 fino alle 10:00'));
        $this->get(route('reports.index', ['periodo' => 'settimana']))->assertInertia(fn (Assert $page) => $page
            ->where('previous.net_cents', 8000));
        $this->travelTo('2027-01-13 10:00:00');
        $this->get(route('reports.index', ['periodo' => 'ieri']))->assertInertia(fn (Assert $page) => $page
            ->where('previous.net_cents', 16000));
    }

    public function test_queries_do_not_grow_with_the_sales()
    {
        $this->actingAs($this->admin);
        $count = function (string $route): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route($route, ['periodo' => 'mese']))->assertOk();

            return count(DB::getQueryLog());
        };
        $routes = ['reports.index', 'reports.sellers', 'reports.margins', 'reports.returns', 'reports.anomalies', 'dashboard'];
        $sale = $this->sale($this->shoe);
        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe, 1, 'difetto')]);
        array_map($count, $routes);
        $before = array_map($count, $routes);

        for ($i = 0; $i < 6; $i++) {
            $this->travel(1)->days();
            $this->actingAs(User::factory()->create());
            $sale = $this->sale($this->article("Nuovo {$i}", 5000), 1);
            $this->giveBack($this->one, $sale, [$this->piece($sale, $sale->lines->first()->variant, 1, 'difetto')]);
        }

        $this->actingAs($this->admin);
        $this->assertSame($before, array_map($count, $routes));
    }
}
