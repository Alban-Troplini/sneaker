<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PriceManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $product;

    private Variant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
        $this->admin = User::factory()->admin()->create(['name' => 'Alba']);
        $this->actingAs($this->admin);
        $this->product = Product::factory()->create(['base_price_cents' => 12990]);
        $this->variant = Variant::factory()->for($this->product)->create(['color' => 'Nero']);
    }

    private function save(string $base, ?string $variant = null): TestResponse
    {
        return $this->put(route('products.prices.update', $this->product), [
            'base_price' => $base,
            'variants' => [['id' => $this->variant->id, 'price' => $variant]],
        ]);
    }

    /**
     * @return list<array{int, string, string|null}>
     */
    private function history(?int $variantId = null): array
    {
        return array_values(PriceHistory::query()
            ->where('variant_id', $variantId)
            ->orderBy('id')
            ->get()
            ->map(fn (PriceHistory $row) => [
                $row->price_cents,
                $row->valid_from->format('d/m H:i'),
                $row->valid_to?->format('d/m H:i'),
            ])->all());
    }

    public function test_changed_base_price_keeps_the_previous_one_in_the_history()
    {
        $this->travelTo('2026-12-15 09:30:00');
        $this->save('99,00')
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('products.prices.edit', $this->product));

        $this->assertSame(9900, $this->product->refresh()->base_price_cents);
        $this->assertSame([
            [12990, '01/12 10:00', '15/12 09:30'],
            [9900, '15/12 09:30', null],
        ], $this->history());

        $this->get(route('products.prices.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->component('products/prices')
            ->where('product.base_price_cents', 9900)
            ->has('history', 2)
            ->where('history.0.price_cents', 9900)
            ->where('history.0.valid_to', null)
            ->where('history.0.user', 'Alba')
            ->where('history.1.price_cents', 12990)
            ->where('history.1.variant', null),
        );
    }

    public function test_variant_price_wins_and_leaving_it_empty_goes_back_to_the_base_price()
    {
        $pricing = new PricingService;
        $this->assertSame(12990, $pricing->priceCents($this->variant));

        $this->travelTo('2026-12-10 10:00:00');
        $this->save('129,90', '149,90')->assertSessionHasNoErrors();
        $this->assertSame(14990, $pricing->priceCents($this->variant->refresh()));

        $this->travelTo('2026-12-20 10:00:00');
        $this->save('129,90')->assertSessionHasNoErrors();
        $this->assertSame(12990, $pricing->priceCents($this->variant->refresh()));

        $this->assertSame([[14990, '10/12 10:00', '20/12 10:00']], $this->history($this->variant->id));
        $this->assertSame([[12990, '01/12 10:00', null]], $this->history());
    }

    public function test_saving_the_same_prices_writes_nothing()
    {
        $this->save('129,90', '149,90');
        $this->travel(1)->days();
        $this->save('129.9', '149,9')->assertSessionHasNoErrors();

        $this->assertDatabaseCount('price_history', 2);
    }

    public function test_product_form_writes_the_history_too()
    {
        $data = [
            'name' => 'Runner X',
            'brand_id' => Brand::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'base_price' => '80',
            'vat_rate' => 22,
            'active' => true,
        ];
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::query()->where('name', 'Runner X')->firstOrFail();

        $this->put(route('products.update', $product), [...$data, 'name' => 'Runner Y'])->assertSessionHasNoErrors();
        $this->assertSame([8000], $product->priceHistory()->pluck('price_cents')->all());

        $this->put(route('products.update', $product), [...$data, 'base_price' => '75'])->assertSessionHasNoErrors();
        $this->assertSame([8000, 7500], $product->priceHistory()->orderBy('id')->pluck('price_cents')->all());
        $this->assertSame(1, $product->priceHistory()->whereNull('valid_to')->count());
        $this->assertSame([$this->admin->id], $product->priceHistory()->pluck('user_id')->unique()->all());
    }

    public function test_wrong_prices_and_variants_of_other_products_are_refused()
    {
        $this->save('')->assertSessionHasErrors('base_price');
        $this->save('0')->assertSessionHasErrors('base_price');
        $this->save('90', 'gratis')->assertSessionHasErrors('variants.0.price');
        $this->save('90', '0')->assertSessionHasErrors('variants.0.price');

        $this->put(route('products.prices.update', $this->product), [
            'base_price' => '90',
            'variants' => [['id' => Variant::factory()->create()->id, 'price' => '10']],
        ])->assertSessionHasErrors('variants.0.id');

        $this->assertSame(12990, $this->product->refresh()->base_price_cents);
        $this->assertSame([[12990, '01/12 10:00', null]], array_slice($this->history(), 0, 1));
    }

    public function test_only_active_variants_are_listed_but_the_history_keeps_them_all()
    {
        $this->save('129,90', '149,90');
        $this->variant->update(['active' => false]);

        $this->get(route('products.prices.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->has('variants', 0)
            ->has('history', 2)
            ->where('history.0.variant', "Nero {$this->variant->size->value}"),
        );
    }

    public function test_seller_cannot_see_or_change_prices()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('products.prices.edit', $this->product))->assertForbidden();
        $this->save('1')->assertForbidden();
        $this->assertSame(12990, $this->product->refresh()->base_price_cents);
    }
}
