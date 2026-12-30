<?php

namespace Tests\Feature\Reports;

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\MakesReports;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class AnomalyReportTest extends TestCase
{
    use ChecksStock, MakesReports, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $admin;

    private User $giulia;

    private Register $register;

    private Variant $shoe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 10:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->giulia = User::factory()->create(['name' => 'Giulia']);
        $this->register = Register::query()->orderBy('id')->firstOrFail();
        $this->shoe = Variant::factory()->for(Product::factory()->create(['name' => 'Runner', 'base_price_cents' => 8000]))->create();
        $this->addStock($this->shoe, Location::ofType(LocationType::Shop), 1);
        $this->openTill($this->register, $this->admin);
        $this->actingAs($this->giulia);
    }

    private function sale(int $qty = 1): Sale
    {
        $this->fill($this->register, $this->shoe, $qty);

        return $this->sellCart($this->register);
    }

    public function test_anomalies_list_the_sale_the_register_and_the_seller()
    {
        $this->sale();
        $strange = $this->sale();
        $this->travel(1)->minutes();
        $this->fill($this->register, $this->shoe);
        $this->shoe->update(['active' => false]);
        $both = $this->sellCart($this->register);

        $this->actingAs($this->admin)->get(route('reports.anomalies'))->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['stock' => 2, 'inactive' => 1])
            ->count('lines', 2)
            ->where('lines.0.sale_id', $both->id)
            ->where('lines.0.inactive', true)
            ->where('lines.1.sale_code', $strange->code)
            ->where('lines.1.seller', 'Giulia')
            ->where('lines.1.register', $this->register->name)
            ->where('lines.1.name', 'Runner')
            ->where('lines.1.stock_anomaly', true)
            ->where('lines.1.inactive', false)
            ->where('closings', []));

        $csv = $this->get(route('reports.anomalies', ['formato' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Senza giacenza e Disattivato"', $csv);
        $this->get(route('reports.anomalies', ['periodo' => 'ieri']))->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['stock' => 0, 'inactive' => 0]));
    }

    public function test_the_dashboard_sums_up_the_day()
    {
        $this->sale(2);

        $this->actingAs($this->admin)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('today.net_cents', 16000)
            ->where('today.sales', 1)
            ->where('today.returns', 0)
            ->where('open_registers.0.name', $this->register->name)
            ->where('open_registers.0.old', false)
            ->where('low_stock', null)
            ->where('anomalies.stock', 1)
            ->where('anomalies.query', ['periodo' => 'date', 'dal' => '2027-01-06', 'al' => '2027-01-12']));

        $this->travel(1)->days();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('today.net_cents', 0)
            ->where('open_registers.0.old', true));
    }

    public function test_without_a_threshold_nothing_is_low_on_stock()
    {
        $this->sale(3);
        $this->actingAs($this->admin);
        $this->get(route('low-stock.index'))->assertInertia(fn (Assert $page) => $page
            ->where('levels', [])
            ->where('has_thresholds', false));

        // Con una soglia di 2, due pezzi bastano e uno no.
        DB::table('stock_levels')->update(['min_qty' => 2, 'qty' => 2]);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('low_stock', 0));
        StockLevel::query()->update(['qty' => 1]);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('low_stock', 1));
        $this->get(route('low-stock.index'))->assertInertia(fn (Assert $page) => $page
            ->where('levels.0.name', 'Runner')
            ->where('levels.0.qty', 1)
            ->where('levels.0.min_qty', 2));

        $this->shoe->product->forceFill(['active' => false])->save();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('low_stock', null));
    }
}
