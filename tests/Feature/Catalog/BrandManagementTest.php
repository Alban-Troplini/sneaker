<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BrandManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_brand_is_created_and_renamed_with_a_unique_name()
    {
        $this->post(route('brands.store'), ['name' => 'Nike'])->assertSessionHasNoErrors();
        $this->post(route('brands.store'), ['name' => 'Nike'])->assertSessionHasErrors('name');
        $this->post(route('brands.store'), ['name' => ''])->assertSessionHasErrors('name');

        $brand = Brand::query()->firstOrFail();
        $this->put(route('brands.update', $brand), ['name' => 'Nike'])->assertSessionHasNoErrors();
        $this->put(route('brands.update', $brand), ['name' => 'Adidas'])->assertSessionHasNoErrors();

        $this->get(route('brands.index'))->assertInertia(fn (Assert $page) => $page
            ->component('brands/index')
            ->has('brands', 1)
            ->where('brands.0.name', 'Adidas')
            ->where('brands.0.products_count', 0),
        );
        $this->get(route('brands.create'))->assertOk();
        $this->get(route('brands.edit', $brand))->assertOk();
    }

    public function test_brand_with_products_cannot_be_deleted()
    {
        $product = Product::factory()->create();

        $this->delete(route('brands.destroy', $product->brand));
        $this->assertModelExists($product->brand);

        $empty = Brand::factory()->create();
        $this->delete(route('brands.destroy', $empty))->assertRedirect(route('brands.index'));
        $this->assertModelMissing($empty);
    }
}
