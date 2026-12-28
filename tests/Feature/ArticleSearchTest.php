<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ArticleSearchTest extends TestCase
{
    use RefreshDatabase;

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
            $this->get(route('articles.index', ['codice' => $text]))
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

    public function test_unknown_wrong_and_sale_codes_are_explained()
    {
        $this->get(route('articles.index'))->assertInertia(fn (Assert $page) => $page->where('problem', null));

        foreach (['V99999999' => 'Nessun articolo', 'S451' => 'vendita', 'ciao' => 'non è un codice'] as $text => $message) {
            $this->get(route('articles.index', ['codice' => $text]))->assertInertia(fn (Assert $page) => $page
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
