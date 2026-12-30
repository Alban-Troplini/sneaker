<?php

namespace Tests\Feature\Reports;

use App\Enums\MarginView;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use App\Support\Reports\MarginFigures;
use App\Support\Reports\MarginReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesPromotions;
use Tests\Concerns\MakesReports;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class MarginReportTest extends TestCase
{
    use MakesPromotions, MakesReports, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $admin;

    private Register $register;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 10:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->register = Register::query()->orderBy('id')->firstOrFail();
        $this->openTill($this->register, $this->admin);
        $this->actingAs($this->admin);
    }

    /** @param  array<string, mixed>  $product */
    private function article(int $cents, string $cost, array $product = []): Variant
    {
        $variant = Variant::factory()->for(Product::factory()->create(['base_price_cents' => $cents, ...$product]))->create();
        $this->setCost($variant, $cost);

        return $variant;
    }

    private function sale(Variant $variant, int $qty = 1): Sale
    {
        $this->fill($this->register, $variant, $qty);

        return $this->sellCart($this->register);
    }

    private function total(string $first = '2027-01-12', ?string $last = null): MarginFigures
    {
        return app(MarginReport::class)->of($this->range($first, $last), MarginView::Product)['total'];
    }

    public function test_prices_and_costs_are_those_of_the_sale()
    {
        $shoe = $this->article(12200, '40.0000');
        $sale = $this->sale($shoe, 2);
        app(PricingService::class)->setBasePrice($shoe->product, 5000, $this->admin);
        $this->setCost($shoe, '90.0000');

        // 122,00 € con IVA sono 100,00 €: due pezzi a 40,00 € di costo.
        $this->assertSame([20000, 8000, 12000, 600], [$this->total()->revenueCents, $this->total()->costCents, $this->total()->marginCents(), $this->total()->marginTenths()]);

        // Il reso toglie il margine di allora, nel giorno in cui si fa.
        $this->travelTo('2027-01-20 10:00:00');
        $this->giveBack($this->register, $sale, [$this->piece($sale, $shoe)]);
        $this->assertSame(-6000, $this->total('2027-01-20')->marginCents());
        $this->assertSame(6000, $this->total('2027-01-01', '2027-01-31')->marginCents());
        $this->assertReportMatches($this->range('2027-01-01', '2027-01-31'));
    }

    public function test_an_unknown_cost_is_reported_and_is_not_profit()
    {
        $unknown = $this->article(5000, '0');
        $sale = $this->sale($unknown, 3);
        $this->sale($this->article(12200, '40.0000'));
        $this->giveBack($this->register, $sale, [$this->piece($sale, $unknown)]);

        $total = $this->total();
        $this->assertSame([10000, 4000, 6000], [$total->revenueCents, $total->costCents, $total->marginCents()]);
        $this->assertSame([2, 10000, 22200], [$total->unknownPieces, $total->unknownCents, $total->grossCents]);

        $this->get(route('reports.margins', ['vista' => 'prodotto']))->assertInertia(fn (Assert $page) => $page
            // Chi non ha un margine sta in fondo.
            ->where('rows.1.id', $unknown->product_id)
            ->where('rows.1.figures.margin_cents', null)
            ->where('rows.1.figures.unknown_pieces', 2));
    }

    public function test_a_known_product_that_came_back_has_a_margin_of_zero()
    {
        $shoe = $this->article(9999, '33.3333');
        $sale = $this->sale($shoe, 3);

        // Un pezzo alla volta: gli arrotondamenti si annullano.
        for ($i = 0; $i < 3; $i++) {
            $this->giveBack($this->register, $sale, [$this->piece($sale, $shoe)]);
        }

        $this->assertSame([0, 0, 0, 0], [$this->total()->revenueCents, $this->total()->costCents, $this->total()->marginCents(), $this->total()->pieces]);
        $this->assertNull($this->total()->marginTenths());
    }

    public function test_promotions_and_sales_below_cost_use_the_price_paid()
    {
        $shoe = $this->article(12200, '60.0000');
        $this->promote([$shoe->product], 60, '2027-01-12 09:00:00', '2027-02-01 00:00:00');
        $this->travel(1)->minutes();
        $this->assertSame(4880, $this->sale($shoe)->total_cents);

        $this->assertSame([4000, 6000, -2000, -500], [$this->total()->revenueCents, $this->total()->costCents, $this->total()->marginCents(), $this->total()->marginTenths()]);
    }

    public function test_the_rows_always_add_up_to_the_total()
    {
        $shoes = Category::factory()->create(['name' => 'Scarpe']);
        $running = Category::factory()->create(['name' => 'Running', 'parent_id' => $shoes->id]);
        $trail = Category::factory()->create(['name' => 'Trail', 'parent_id' => $running->id]);
        $shirts = Category::factory()->create(['name' => 'Maglie']);
        $nike = Brand::factory()->create();

        foreach ([[$shoes, 9999, '33.3333', 22], [$running, 7777, '21.6667', 22], [$trail, 3333, '9.9999', 10], [$trail, 1111, '0', 4], [$shirts, 1999, '7.1250', 5]] as $i => [$category, $cents, $cost, $vat]) {
            $this->sale($this->article($cents, $cost, ['category_id' => $category->id, 'vat_rate' => $vat, ...($i % 2 ? ['brand_id' => $nike->id] : [])]), $i + 1);
        }

        $report = app(MarginReport::class);
        $range = $this->range('2027-01-12');
        $all = $report->of($range, MarginView::Category)['total'];

        foreach (MarginView::cases() as $view) {
            foreach ([null, $shoes, $running, $trail, $shirts] as $category) {
                foreach ([null, $nike] as $brand) {
                    ['rows' => $rows, 'total' => $total] = $report->of($range, $view, $category?->id, $brand?->id);
                    $sum = array_reduce($rows, fn (MarginFigures $sum, array $row) => $sum->plus($row['figures']), new MarginFigures);
                    $this->assertEquals($total, $sum);
                }
            }
        }

        $names = fn (?Category $open) => array_column($report->of($range, MarginView::Category, $open?->id)['rows'], 'own', 'label');
        $this->assertEquals(['Scarpe' => false, 'Maglie' => false], $names(null));
        $this->assertEquals(['Scarpe' => true, 'Running' => false], $names($shoes));
        $this->assertEquals(['Running' => true, 'Trail' => false], $names($running));
        $this->assertEquals(['Trail' => true], $names($trail));
        $this->assertSame($all->grossCents, $report->of($range, MarginView::Category, $shoes->id)['total']->grossCents + $report->of($range, MarginView::Category, $shirts->id)['total']->grossCents);
        $this->assertReportMatches($range);
    }

    public function test_the_csv_opens_in_excel_with_the_totals_of_the_page()
    {
        $this->sale($this->article(12200, '40.0000', ['name' => '=CMD("x";1)', 'brand_id' => Brand::factory()->create(['name' => 'Città'])->id]), 10);
        $this->sale($this->article(5000, '0', ['name' => 'Ignoto']));

        $response = $this->get(route('reports.margins', ['vista' => 'prodotto', 'formato' => 'csv']))->assertOk()->assertDownload('margini-prodotto-2027-01-12.csv');
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}Prodotto;", $csv);
        $rows = array_map(fn (string $line) => str_getcsv($line, ';', '"', ''), explode("\r\n", trim(substr($csv, 3))));
        $this->assertSame('\'=CMD("x";1)', $rows[1][0]);
        $this->assertStringStartsWith('Città', $rows[1][1]);
        $this->assertSame(['Totale', '', '11', '1270,00', '1000,00', '400,00', '600,00', '60,0', '1', '50,00'], $rows[3]);
        $this->get(route('reports.margins'))->assertInertia(fn (Assert $page) => $page
            ->where('total.gross_cents', 127000)
            ->where('total.margin_cents', 60000));
    }

    public function test_wrong_filters_in_the_address_are_ignored()
    {
        $this->sale($this->article(5000, '1.0000'));

        foreach (['?periodo=domani&vista=x&categoria=999&marca=-1', '?periodo[]=a&vista[]=b', '?periodo=date&dal=2027-02-30', '?periodo=date&dal=x&al[]=y'] as $query) {
            $this->get(route('reports.margins').$query)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('period.kind', 'oggi')
                ->where('filters', ['vista' => 'categoria', 'categoria' => null, 'marca' => null])
                ->where('total.gross_cents', 5000));
        }
    }
}
