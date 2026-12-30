<?php

namespace Tests\Feature\Stock;

use App\Enums\LocationType;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use App\Models\Variant;
use App\Support\LowStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\TestCase;

class LowStockTest extends TestCase
{
    use ChecksStock, RefreshDatabase;

    private Category $shoes;

    private Category $running;

    private Location $shop;

    private Location $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shoes = Category::factory()->create(['min_stock' => 2]);
        $this->running = Category::factory()->create(['parent_id' => $this->shoes->id]);
        $this->shop = Location::ofType(LocationType::Shop);
        $this->warehouse = Location::ofType(LocationType::Warehouse);
        $this->actingAs(User::factory()->admin()->create());
    }

    /** @param  array<string, mixed>  $product */
    private function article(Category $category, int $shop, array $product = []): Variant
    {
        $variant = Variant::factory()->for(Product::factory()->create(['category_id' => $category->id, ...$product]))->create();
        $this->addStock($variant, $this->warehouse, 5);

        if ($shop !== 0) {
            $this->addStock($variant, $this->shop, $shop);
        }

        return $variant;
    }

    /** @return list<int> */
    private function low(): array
    {
        return app(LowStock::class)->query()->orderBy('variants.id')->pluck('variants.id')->all();
    }

    public function test_the_nearest_threshold_wins()
    {
        $enough = $this->article($this->shoes, 2);
        $one = $this->article($this->shoes, 1);
        $inherited = $this->article($this->running, 1);
        $own = $this->article($this->running, 3, ['min_stock' => 4]);
        $never = $this->article($this->running, 0, ['min_stock' => 0]);
        $this->assertSame([$one->id, $inherited->id, $own->id], $this->low());

        // La sottocategoria con una soglia sua non prende più quella di sopra.
        $this->running->update(['min_stock' => 1]);
        $this->assertSame([$one->id, $own->id], $this->low());
        $this->running->update(['min_stock' => 0]);
        $this->assertSame([$one->id, $own->id], $this->low());
        $this->shoes->update(['min_stock' => 3]);
        $this->assertSame([$enough->id, $one->id, $own->id], $this->low());
    }

    public function test_only_the_shop_counts_and_the_page_shows_the_warehouse()
    {
        // In negozio non c'è mai stata: la riga della giacenza manca, ma i pezzi sono zero.
        $variant = $this->article($this->shoes, 0);
        $this->article($this->shoes, 1);

        $this->get(route('low-stock.index'))->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['low' => 2, 'out' => 1])
            ->count('variants', 2));
        $row = collect($this->get(route('low-stock.index'))->inertiaProps('variants'))->firstWhere('id', $variant->id);
        $this->assertSame([0, 5, 2], [$row['shop'], $row['warehouse'], $row['threshold']]);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('low_stock', ['low' => 2, 'out' => 1]));
    }

    public function test_inactive_and_never_received_articles_do_not_count()
    {
        $this->article($this->shoes, 0, ['active' => false]);
        $this->article($this->shoes, 0)->update(['active' => false]);
        Variant::factory()->for(Product::factory()->create(['category_id' => $this->shoes->id]))->create();

        $this->assertSame([], $this->low());
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('low_stock', ['low' => 0, 'out' => 0]));
    }

    public function test_without_a_threshold_nothing_is_low_on_stock()
    {
        $this->shoes->update(['min_stock' => null]);
        $this->article($this->running, 0);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('low_stock', null));
        $this->get(route('low-stock.index'))->assertInertia(fn (Assert $page) => $page->where('variants', [])->where('counts', null));
    }

    public function test_the_threshold_is_saved_from_the_category_and_the_product()
    {
        $category = ['name' => 'Scarpe', 'parent_id' => '', 'size_system_id' => $this->shoes->size_system_id];
        $product = Product::factory()->create(['category_id' => $this->shoes->id]);
        $data = ['name' => 'Runner', 'brand_id' => $product->brand_id, 'category_id' => $product->category_id, 'base_price' => '99,90', 'vat_rate' => 22, 'active' => true];

        foreach (['3' => 3, '0' => 0, '' => null] as $text => $saved) {
            $this->put(route('categories.update', $this->shoes), [...$category, 'min_stock' => (string) $text])->assertSessionHasNoErrors();
            $this->put(route('products.update', $product), [...$data, 'min_stock' => (string) $text])->assertSessionHasNoErrors();
            $this->assertSame([$saved, $saved], [$this->shoes->refresh()->min_stock, $product->refresh()->min_stock]);
        }

        foreach (['-1', '1,5', 'due', '1000'] as $wrong) {
            $this->put(route('categories.update', $this->shoes), [...$category, 'min_stock' => $wrong])->assertSessionHasErrors('min_stock');
            $this->put(route('products.update', $product), [...$data, 'min_stock' => $wrong])->assertSessionHasErrors('min_stock');
        }
    }

    public function test_the_migration_starts_main_categories_from_two()
    {
        $this->shoes->update(['min_stock' => null]);
        $migration = require database_path('migrations/2027_01_08_100000_add_min_stock_to_categories_and_products.php');
        $migration->down();
        $migration->up();

        $this->assertSame([2, null], [$this->shoes->refresh()->min_stock, $this->running->refresh()->min_stock]);
    }
}
