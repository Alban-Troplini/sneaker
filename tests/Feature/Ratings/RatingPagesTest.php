<?php

namespace Tests\Feature\Ratings;

use App\Enums\LocationType;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\RatingCriterion;
use App\Models\Register;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\MakesPromotions;
use Tests\Concerns\MakesRatings;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

/**
 * Elenco e confronto, con vendite e resi veri.
 */
class RatingPagesTest extends TestCase
{
    use ChecksStock, MakesPromotions, MakesRatings, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $admin;

    private Register $register;

    private Category $shoes;

    private Variant $runner;

    private Variant $boot;

    private RatingCriterion $sole;

    private RatingCriterion $comfort;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 10:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->register = Register::query()->orderBy('id')->firstOrFail();
        $this->openTill($this->register, $this->admin);
        $this->shoes = Category::factory()->create(['name' => 'Scarpe']);
        ['Suola' => $this->sole, 'Comfort' => $this->comfort] = $this->criteria($this->shoes, 'Suola', 'Comfort');
        $this->runner = $this->article('Runner', 9000);
        $this->boot = $this->article('Stivale', 12000);
    }

    private function article(string $name, int $cents = 5000, ?Category $category = null): Variant
    {
        $variant = Variant::factory()->for(Product::factory()->for($category ?? $this->shoes)->create(['name' => $name, 'base_price_cents' => $cents]))->create();
        $this->addStock($variant, Location::ofType(LocationType::Shop), 100);

        return $variant;
    }

    private function sold(Variant $variant, int $qty): Sale
    {
        $this->fill($this->register, $variant, $qty);

        return $this->sellCart($this->register);
    }

    /** @return array<string, mixed> */
    private function defects(Variant $variant): array
    {
        return $this->get(route('products.ratings.edit', $variant->product_id))->assertOk()->inertiaProps('defects');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function names(array $query = []): array
    {
        return array_column($this->get(route('ratings.index', $query))->assertOk()->inertiaProps('products'), 'name');
    }

    /** @return array<string, mixed> */
    private function compare(Variant ...$variants): array
    {
        return $this->get(route('ratings.compare', ['prodotti' => implode(',', array_map(fn (Variant $variant) => $variant->product_id, $variants))]))->assertOk()->inertiaProps();
    }

    public function test_defects_count_the_reason_and_not_the_condition()
    {
        $sale = $this->sold($this->runner, 10);
        $this->assertSame(['percent_tenths' => 0, 'sold' => 10, 'defective' => 0, 'reliable' => false], $this->defects($this->runner));

        // Reso per taglia di un pezzo rovinato: non è un difetto del modello.
        $this->giveBack($this->register, $sale, [$this->piece($sale, $this->runner, 1, 'taglia', 'difettoso')]);
        $this->assertSame(0, $this->defects($this->runner)['defective']);

        // Un difetto lieve su un pezzo ancora vendibile invece conta.
        $this->giveBack($this->register, $sale, [$this->piece($sale, $this->runner, 1, 'difetto', 'vendibile')]);
        $this->assertSame(['percent_tenths' => 100, 'sold' => 10, 'defective' => 1, 'reliable' => false], $this->defects($this->runner));

        // Il resto della stessa riga, in un altro reso.
        $this->giveBack($this->register, $sale, [$this->piece($sale, $this->runner, 3, 'difetto', 'difettoso')]);
        $this->assertSame([400, 10, 4], array_slice(array_values($this->defects($this->runner)), 0, 3));
        $this->assertNull($this->defects($this->boot)['percent_tenths']);
    }

    public function test_every_variant_and_sale_of_the_model_counts_once()
    {
        $other = Variant::factory()->for($this->runner->product)->create(['color' => 'Rosso']);
        $this->addStock($other, Location::ofType(LocationType::Shop), 100);
        $this->fill($this->register, $this->runner, 15);
        $this->fill($this->register, $other, 5);
        $first = $this->sellCart($this->register);
        $second = $this->sold($this->runner, 30);
        $this->giveBack($this->register, $first, [
            $this->piece($first, $this->runner, 1, 'difetto', 'difettoso'),
            $this->piece($first, $this->runner, 1, 'difetto', 'vendibile'),
            $this->piece($first, $other, 1, 'taglia'),
        ]);

        $this->assertSame(['percent_tenths' => 40, 'sold' => 50, 'defective' => 2, 'reliable' => true], $this->defects($this->runner));
        $this->travelTo('2028-06-01 10:00:00');
        $this->giveBack($this->register, $second, [$this->piece($second, $this->runner, 3, 'difetto', 'difettoso')]);
        $this->assertSame(100, $this->defects($this->runner)['percent_tenths']);
    }

    public function test_the_new_sale_of_an_exchange_is_a_sale()
    {
        $sale = $this->sold($this->runner, 1);
        $this->giveBack($this->register, $sale, [$this->piece($sale, $this->runner, 1, 'difetto', 'difettoso')], [$this->runner->id => 1]);

        $this->assertSame(['percent_tenths' => 500, 'sold' => 2, 'defective' => 1, 'reliable' => false], $this->defects($this->runner));
    }

    public function test_the_list_is_sorted_by_average_with_unrated_products_last_and_easy_to_find()
    {
        $this->article('Ciabatta');
        $this->rate($this->runner->product, [$this->sole->id => 4, $this->comfort->id => 4]);
        $this->rate($this->boot->product, [$this->sole->id => 5]);

        $this->assertSame(['Stivale', 'Runner', 'Ciabatta'], $this->names());
        $this->assertSame(['Ciabatta'], $this->names(['non_votati' => 1]));
        $this->assertSame(['Runner'], $this->names(['cerca' => 'runn']));
        $this->get(route('ratings.index'))->assertInertia(fn (Assert $page) => $page
            ->component('ratings/index')
            ->where('unrated_count', 1)
            ->where('products.0.score', ['average_tenths' => 50, 'votes' => 1, 'criteria' => 2])
            ->where('products.0.criteria_from.path', 'Scarpe')
            ->missing('products.0.base_price_cents'));

        // Un voto che non conta più: il prodotto torna tra i non votati.
        $this->switchCriterion($this->sole, false);
        $this->assertSame(['Runner', 'Ciabatta', 'Stivale'], $this->names());
        $this->assertSame(['Ciabatta', 'Stivale'], $this->names(['non_votati' => 1]));
    }

    public function test_the_list_is_filtered_by_category_with_its_subcategories()
    {
        $running = Category::factory()->create(['parent_id' => $this->shoes->id]);
        $this->article('Trail', 5000, $running);
        $this->article('Maglia', 2000, Category::factory()->create());

        $this->assertSame(['Trail'], $this->names(['categoria' => $running->id]));
        $this->assertEqualsCanonicalizing(['Runner', 'Stivale', 'Trail'], $this->names(['categoria' => $this->shoes->id]));
        $this->assertCount(4, $this->names());
    }

    public function test_sorting_by_defects_puts_reliable_figures_first()
    {
        $new = $this->article('Appena arrivata');
        $lucky = $this->article('Una sola');
        $one = $this->sold($lucky, 1);
        $this->giveBack($this->register, $one, [$this->piece($one, $lucky, 1, 'difetto', 'difettoso')]);
        $many = $this->sold($this->runner, 20);
        $this->giveBack($this->register, $many, [$this->piece($many, $this->runner, 1, 'difetto', 'difettoso')]);
        $boots = $this->sold($this->boot, 20);
        $this->giveBack($this->register, $boots, [$this->piece($boots, $this->boot, 3, 'difetto', 'difettoso')]);

        $this->assertSame(['Stivale', 'Runner', 'Una sola', $new->product->name], $this->names(['ordine' => 'difetti']));
    }

    public function test_the_number_of_queries_does_not_grow_with_the_products()
    {
        $count = function (string $url): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get($url)->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $list = route('ratings.index', ['ordine' => 'difetti']);
        // La prima richiesta legge anche il ruolo dell'utente.
        $this->get($list);
        $ids = [];
        $few = $count($list);
        $two = $count(route('ratings.compare', ['prodotti' => "{$this->runner->product_id},{$this->boot->product_id}"]));

        foreach (range(1, 20) as $number) {
            $variant = $this->article("Altra {$number}");
            $this->rate($variant->product, [$this->sole->id => 3]);
            $ids[] = $variant->product_id;
        }

        $this->assertSame($few, $count($list));
        $this->assertSame($two, $count(route('ratings.compare', ['prodotti' => implode(',', array_slice($ids, 0, 4))])));
    }

    public function test_two_shoes_are_compared_with_the_highest_vote_of_each_row()
    {
        $this->rate($this->runner->product, [$this->sole->id => 4, $this->comfort->id => 3]);
        $this->rate($this->boot->product, [$this->sole->id => 2, $this->comfort->id => 3]);
        $this->promote([$this->runner->product], 20, '2027-01-11 09:00:00', '2027-01-20 09:00:00');
        [$runner, $boot] = [$this->runner->product_id, $this->boot->product_id];

        $this->get(route('ratings.compare', ['prodotti' => "{$boot},{$runner}"]))->assertInertia(fn (Assert $page) => $page
            ->component('ratings/compare')
            ->where('problem', null)
            // Nell'ordine dell'indirizzo.
            ->where('products.0.name', 'Stivale')
            ->where('products.1.name', 'Runner')
            ->where('products.1.price.price_cents', 7200)
            ->where('products.1.price.list_price_cents', 9000)
            ->where('criteria.0.scores', [$boot => 2, $runner => 4])
            ->where('criteria.0.best', [$runner])
            // A pari merito non c'è un voto più alto.
            ->where('criteria.1.best', [])
            ->where('best_average', [$runner]));
    }

    public function test_only_products_with_the_same_criteria_are_compared()
    {
        $running = Category::factory()->create(['parent_id' => $this->shoes->id]);
        $trail = $this->article('Trail', 5000, $running);
        $this->assertNull($this->compare($this->runner, $trail)['problem']);

        $shirts = Category::factory()->create(['name' => 'Maglie']);
        $shirt = $this->article('Polo', 3000, $shirts);
        $this->assertStringContainsString('Senza criteri', $this->compare($this->runner, $shirt)['problem']);

        $this->criteria($shirts, 'Tessuto');
        $page = $this->compare($this->runner, $shirt);
        $this->assertStringContainsString('Runner con quelli di Scarpe, Polo con quelli di Maglie', $page['problem']);
        $this->assertSame([], $page['products']);

        $this->criteria($running, 'Grip');
        $this->assertNotNull($this->compare($this->runner, $trail)['problem']);
    }

    public function test_from_two_to_four_products_and_odd_addresses()
    {
        $extra = array_map(fn (int $number) => $this->article("Altra {$number}"), range(1, 3));

        $this->assertCount(4, $this->compare($this->runner, $this->boot, $extra[0], $extra[1])['products']);
        $this->assertStringContainsString('al massimo 4', $this->compare($this->runner, $this->boot, ...$extra)['problem']);
        $this->assertStringContainsString('almeno 2', $this->compare($this->runner, $this->runner)['problem']);

        foreach (['', 'abc', '999999', '-1,0', "{$this->runner->product_id},999999"] as $odd) {
            $this->get(route('ratings.compare', ['prodotti' => $odd]))->assertInertia(fn (Assert $page) => $page->whereNot('problem', null)->has('products', 0));
        }
    }

    public function test_costs_and_margins_are_only_for_those_who_can_see_them()
    {
        // 90 € con IVA al 22% sono 73,77 € senza; costo 43,21 €.
        $this->runner->forceFill(['avg_cost' => '43.2100'])->save();
        $page = $this->compare($this->runner, $this->boot);
        $this->assertSame(['average_cost' => '43.2100', 'margin_cents' => 3056, 'margin_tenths' => 414, 'known' => 1, 'variants' => 1], $page['products'][0]['margin']);
        // Mai caricato: nessun margine, non uno pieno.
        $this->assertSame(['average_cost' => null, 'margin_cents' => null, 'margin_tenths' => null, 'known' => 0, 'variants' => 1], $page['products'][1]['margin']);

        $role = Role::query()->create(['name' => 'tecnico', 'permissions' => ['ratings.manage']]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $url = route('ratings.compare', ['prodotti' => "{$this->runner->product_id},{$this->boot->product_id}"]);
        $response = $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->has('products', 2)->missing('products.0.margin'));
        $this->assertStringNotContainsString('43.21', (string) $response->getContent());
        $this->assertStringNotContainsString('avg_cost', (string) $response->getContent());
    }

    public function test_average_cost_is_weighted_by_the_pieces_left_and_prices_show_their_range()
    {
        $red = Variant::factory()->for($this->runner->product)->create(['color' => 'Rosso']);
        Variant::factory()->for($this->runner->product)->create(['color' => 'Verde']);
        $this->addStock($red, Location::ofType(LocationType::Shop), 300);
        $this->runner->forceFill(['avg_cost' => '20.0000'])->save();
        $red->forceFill(['avg_cost' => '40.0000', 'price_cents' => 11000])->save();
        $page = $this->compare($this->runner, $this->boot)['products'][0];

        $this->assertSame('35.0000', $page['margin']['average_cost']);
        $this->assertSame([2, 3], [$page['margin']['known'], $page['margin']['variants']]);
        $this->assertSame([9000, 11000], [$page['price']['price_cents'], $page['price']['up_to_cents']]);
    }

    public function test_products_already_chosen_come_back_from_the_comparison()
    {
        $this->get(route('ratings.index', ['scelti' => "{$this->runner->product_id},{$this->boot->product_id},999"]))
            ->assertInertia(fn (Assert $page) => $page->has('chosen', 2)->where('chosen.0.name', 'Runner'));
    }

    public function test_seller_pages_never_contain_ratings()
    {
        $this->rate($this->runner->product, [$this->sole->id => 4]);
        $this->actingAs(User::factory()->create());

        foreach ([
            route('articles.index', ['cerca' => 'Runner']),
            route('articles.show', $this->runner),
            route('till.products', ['cerca' => 'Runner']),
        ] as $url) {
            $content = (string) $this->get($url)->assertOk()->getContent();

            foreach (['ratings', 'score', 'Suola', 'defective', 'margin', 'avg_cost'] as $secret) {
                $this->assertStringNotContainsString($secret, $content);
            }
        }
    }
}
