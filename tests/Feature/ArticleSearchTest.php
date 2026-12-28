<?php

namespace Tests\Feature;

use App\Enums\LocationType;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\TestCase;

class ArticleSearchTest extends TestCase
{
    use ChecksStock, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_seller_scans_a_code_and_sees_the_right_variant_without_costs()
    {
        $product = Product::factory()->create(['name' => 'Runner X', 'base_price_cents' => 12990]);
        Variant::factory()->for($product)->create(['color' => 'Bianco']);
        $black = Variant::factory()->for($product)->create(['color' => 'Nero']);

        foreach ([$black->qr_code, strtolower($black->qr_code), (string) $black->id] as $text) {
            $this->get(route('articles.index', ['cerca' => $text]))
                ->assertRedirect(route('articles.show', $black->qr_code));
        }

        $this->get(route('articles.show', $black->qr_code))->assertInertia(fn (Assert $page) => $page
            ->component('articles/show')
            ->where('article.name', 'Runner X')
            ->where('article.color', 'Nero')
            ->where('article.price_cents', 12990)
            ->where('article.active', true)
            ->missing('article.avg_cost'),
        );
    }

    public function test_seller_finds_articles_by_name_and_brand_with_price_and_stock_by_size_and_location()
    {
        $product = Product::factory()->for(Brand::factory()->create(['name' => 'Nike']))->create(['name' => 'Air Max 574', 'base_price_cents' => 12990]);
        [$small, $large] = $product->category->sizeSystem->sizes->take(2)->all();
        $first = Variant::factory()->for($product)->create(['size_id' => $small->id]);
        $second = Variant::factory()->for($product)->create(['size_id' => $large->id]);
        $second->forceFill(['price_cents' => 9990, 'avg_cost' => '43.2100'])->save();
        Product::factory()->create(['name' => 'Sandalo']);
        $warehouse = Location::ofType(LocationType::Warehouse);
        $this->addStock($second, $warehouse, 3);

        // "574" è anche un numero di codice possibile: deve trovare il nome.
        foreach (['air', 'nike max', 'NIKE', '574'] as $text) {
            $this->get(route('articles.index', ['cerca' => $text]))
                ->assertInertia(fn (Assert $page) => $page
                    ->component('articles/index')
                    ->where('search', $text)
                    ->where('problem', null)
                    ->has('locations', 3)
                    ->has('products', 1)
                    ->where('products.0.name', 'Air Max 574')
                    ->where('products.0.price_cents', 12990)
                    ->where('products.0.variants.0.code', $first->qr_code)
                    ->where('products.0.variants.0.price_cents', 12990)
                    ->where('products.0.variants.0.stock', [])
                    ->where('products.0.variants.1.price_cents', 9990)
                    ->where('products.0.variants.1.stock', [['location_id' => $warehouse->id, 'qty' => 3]]))
                ->assertDontSee('43.21')
                ->assertDontSee('avg_cost')
                ->assertDontSee('last_costs');
        }

        // Dalla scheda di una taglia si vedono anche le altre.
        $this->get(route('articles.show', $first->qr_code))->assertInertia(fn (Assert $page) => $page
            ->where('article.id', $first->id)
            ->has('product.variants', 2)
            ->has('locations', 3),
        );
    }

    public function test_deactivated_articles_are_found_only_while_there_are_pieces_left()
    {
        $variant = Variant::factory()->for(Product::factory()->inactive()->create(['name' => 'Fuori Stagione']))->create(['active' => false]);
        $search = fn () => $this->getJson(route('articles.list', ['cerca' => 'stagione']))->json('products.*.id');

        $this->assertSame([], $search());

        $this->addStock($variant, Location::ofType(LocationType::Shop), 1);
        $this->assertSame([$variant->product_id], $search());
    }

    public function test_the_list_shows_every_article_and_recognizes_a_scanned_code()
    {
        $variants = Variant::factory()->count(21)->create();
        $list = fn (array $query) => $this->getJson(route('articles.list', $query))->assertOk()
            ->assertJsonMissingPath('products.0.last_costs')
            ->assertJsonMissingPath('products.0.variants.0.avg_cost');

        $list([])->assertJsonCount(20, 'products')->assertJson(['more' => true, 'variant_id' => null]);
        $list(['pagina' => 2])->assertJsonCount(1, 'products')->assertJson(['more' => false]);
        $list(['cerca' => $variants[3]->qr_code])->assertJsonCount(1, 'products')->assertJson(['variant_id' => $variants[3]->id]);
        $list(['cerca' => 'V99999999'])->assertJsonCount(0, 'products')->assertJson(['variant_id' => null]);
    }

    public function test_unknown_wrong_and_sale_codes_are_explained()
    {
        $this->get(route('articles.index'))->assertInertia(fn (Assert $page) => $page->where('problem', null));

        foreach (['V99999999' => 'Nessun articolo', 'S451' => 'vendita', 'ciao' => 'Nessun articolo trovato'] as $text => $message) {
            $this->get(route('articles.index', ['cerca' => $text]))->assertInertia(fn (Assert $page) => $page
                ->component('articles/index')
                ->where('problem', fn (string $problem) => str_contains($problem, $message)),
            );
        }

        $this->get('/articoli/V99999999')->assertNotFound();
    }

    public function test_variant_price_wins_and_inactive_product_is_reported()
    {
        $variant = Variant::factory()->for(Product::factory()->inactive())->create();
        $variant->forceFill(['price_cents' => 5000])->save();

        $this->get(route('articles.show', $variant->qr_code))->assertInertia(fn (Assert $page) => $page
            ->where('article.price_cents', 5000)
            ->where('article.active', false),
        );
    }

    public function test_qr_image_is_for_logged_in_users_only()
    {
        $variant = Variant::factory()->create();

        $response = $this->get(route('articles.qr', $variant->qr_code))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('<svg', (string) $response->getContent());

        $this->app['auth']->logout();
        $this->get(route('articles.qr', $variant->qr_code))->assertRedirect(route('login'));
    }
}
