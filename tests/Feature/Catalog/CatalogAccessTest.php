<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_cannot_open_or_change_the_catalog()
    {
        $product = Product::factory()->create();
        $this->actingAs(User::factory()->create());

        foreach (['products', 'categories', 'brands', 'size-systems'] as $section) {
            $this->get(route("{$section}.index"))->assertForbidden();
            $this->get(route("{$section}.create"))->assertForbidden();
            $this->post(route("{$section}.store"), ['name' => 'Intruso'])->assertForbidden();
        }

        $this->get(route('products.edit', $product))->assertForbidden();
        $this->put(route('products.update', $product), ['name' => 'Intruso'])->assertForbidden();
        $this->delete(route('brands.destroy', $product->brand))->assertForbidden();
        $this->delete(route('categories.destroy', $product->category))->assertForbidden();
        $this->delete(route('size-systems.destroy', $product->category->sizeSystem))->assertForbidden();
    }

    public function test_guests_are_sent_to_the_login()
    {
        $this->get(route('products.index'))->assertRedirect(route('login'));
    }
}
