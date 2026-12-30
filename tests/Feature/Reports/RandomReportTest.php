<?php

namespace Tests\Feature\Reports;

use App\Enums\LocationType;
use App\Enums\PaymentMethod;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use App\Services\RegisterSessionService;
use App\Support\SaleBalance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\MakesReports;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

/**
 * Vendite, resi e cambi a caso su tre casse, anche oltre la mezzanotte, con
 * prezzi e costi che cambiano: i totali di ogni giorno e di tutto il periodo
 * devono coincidere con le chiusure al centesimo.
 */
class RandomReportTest extends TestCase
{
    use ChecksStock, MakesReports, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private const OPERATIONS = 150;

    public function test_random_sales_returns_and_exchanges_match_the_closings()
    {
        mt_srand(15);
        $this->travelTo('2027-03-26 09:00:00');
        $admin = User::factory()->admin()->create();
        $sellers = User::factory()->count(3)->create()->all();
        $registers = [...Register::query()->orderBy('id')->get()->all(), Register::query()->create(['name' => 'Cassa 3', 'active' => true])];
        $parent = Category::factory()->create();
        $categories = [$parent, Category::factory()->create(['parent_id' => $parent->id]), Category::factory()->create()];
        $variants = [];

        for ($i = 0; $i < 9; $i++) {
            $variants[] = $variant = Variant::factory()->for(Product::factory()->create([
                'base_price_cents' => mt_rand(199, 19999),
                'vat_rate' => [22, 10, 5, 4][$i % 4],
                'category_id' => $categories[$i % 3]->id,
            ]))->create();
            $this->setCost($variant, $i % 4 === 3 ? '0' : number_format(mt_rand(10000, 800000) / 10000, 4, '.', ''));
            $this->addStock($variant, Location::ofType(LocationType::Shop), mt_rand(1, 20));
        }

        $sessions = app(RegisterSessionService::class);
        $done = ['vendite' => 0, 'resi' => 0, 'cambi' => 0];

        for ($i = 0; $i < self::OPERATIONS; $i++) {
            $this->travel(mt_rand(1, 60))->minutes();
            $register = $registers[mt_rand(0, 2)];
            $user = $sellers[mt_rand(0, 2)];
            $this->actingAs($user);
            $session = $sessions->current($register) ?? $this->openTill($register, $user, mt_rand(0, 30000));
            $sale = mt_rand(0, 2) === 0 ? $this->returnable() : null;

            if ($sale === null) {
                $this->fill($register, $variants[mt_rand(0, 8)], mt_rand(1, 3));
                $this->fill($register, $variants[mt_rand(0, 8)], mt_rand(1, 2));
                $total = $this->payment($register)['total_cents'];
                $this->sellCart($register, ['card_cents' => [0, $total, mt_rand(0, $total)][mt_rand(0, 2)]]);
                $done['vendite']++;
            } else {
                $items = mt_rand(0, 1) === 0 ? [] : [$variants[mt_rand(0, 8)]->id => mt_rand(1, 2)];
                $done[$this->giveSomeBack($register, $sale, $items)->outcome->value === 'cambio' ? 'cambi' : 'resi']++;
            }

            match (mt_rand(0, 11)) {
                0 => $this->closeTill($session, $user, mt_rand(-500, 500)),
                1 => app(PricingService::class)->setBasePrice($variants[mt_rand(0, 8)]->product, mt_rand(199, 19999), $admin),
                default => null,
            };
        }

        $this->assertGreaterThan(10, min($done));
        $this->assertPaymentsMatch();

        // Prima con le casse aperte, poi chiuse.
        foreach ([false, true] as $closed) {
            if ($closed) {
                RegisterSession::query()->open()->get()->each(fn (RegisterSession $session) => $this->closeTill($session, $admin));
            }

            $net = 0;

            for ($day = $first = now()->toImmutable()->parse('2027-03-26'); $day <= now(); $day = $day->addDay()) {
                $net += $this->assertReportMatches($this->range($day->toDateString()))->netCents();
            }

            $all = $this->range($first->toDateString(), now()->toDateString());
            $this->assertSame($net, $this->assertReportMatches($all)->netCents());
        }

        $this->assertEqualsClosings($all);
    }

    private function returnable(): ?Sale
    {
        $sales = Sale::query()->with(['lines', 'returnLines'])->where('sold_at', '>', now()->subDays(14))->get()
            ->filter(fn (Sale $sale) => $sale->lines->sum('qty') > $sale->returnLines->sum('qty'))
            ->values();

        return $sales->isEmpty() ? null : $sales[mt_rand(0, $sales->count() - 1)];
    }

    /**
     * Uno o più pezzi di una riga, con il rimborso diviso come si può.
     *
     * @param  array<int, int>  $items
     */
    private function giveSomeBack(Register $register, Sale $sale, array $items): SaleReturn
    {
        $line = $sale->lines->first(fn ($line) => $line->qty > $sale->returnLines->where('sale_line_id', $line->id)->sum('qty'));
        $left = $line->qty - $sale->returnLines->where('sale_line_id', $line->id)->sum('qty');
        $draft = $this->draft($sale, [$this->piece($sale, $line->variant, mt_rand(1, $left), ['taglia', 'ripensamento', 'difetto'][mt_rand(0, 2)])], $items);
        $difference = $draft['items_total_cents'] - $draft['total_cents'];
        $balance = SaleBalance::of($sale);
        $card = $difference < 0
            ? mt_rand(max(0, -$difference - $balance->refundable(PaymentMethod::Cash)), min(-$difference, $balance->refundable(PaymentMethod::Card)))
            : mt_rand(0, $difference);
        $cash = abs($difference) - $card;

        return SaleReturn::query()->findOrFail($this->send($register, [
            ...$draft,
            'card_cents' => $card,
            'cash_cents' => $cash,
            'cash_received_cents' => $difference > 0 && $cash > 0 ? $cash : null,
        ])->assertOk()->json('id'));
    }
}
