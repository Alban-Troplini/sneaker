<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\SizeSystem;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VariantGridTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    /** @var array<string, int> */
    private array $sizes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
        $this->product = Product::factory()->create();
        $this->sizes = $this->product->category->sizeSystem->sizes->pluck('id', 'value')->all();
    }

    /**
     * @param  list<string>  $sizes
     * @return array<string, mixed>
     */
    private function color(string $name, array $sizes, ?string $original = null): array
    {
        return [
            'original' => $original,
            'name' => $name,
            'size_ids' => array_map(fn (string $size) => $this->sizes[$size], $sizes),
        ];
    }

    /**
     * @param  array<string, mixed>  ...$colors
     */
    private function save(array ...$colors): TestResponse
    {
        return $this->put(route('products.variants.update', $this->product), ['colors' => $colors]);
    }

    public function test_grid_creates_one_variant_with_its_own_code_per_color_and_size()
    {
        $this->save($this->color('Nero', ['41', '42']), $this->color('Bianco', ['42']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('products.variants.edit', $this->product));

        $variants = Variant::query()->get();

        $this->assertCount(3, $variants);
        $this->assertCount(3, $variants->pluck('qr_code')->unique());

        foreach ($variants as $variant) {
            $this->assertSame(sprintf('V%08d', $variant->id), $variant->qr_code);
        }

        $this->get(route('products.variants.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->component('products/variants')
            ->where('colors.0.name', 'Nero')
            ->where('colors.0.size_ids', [$this->sizes['41'], $this->sizes['42']])
            ->has('variants', 3)
            ->missing('variants.0.avg_cost'),
        );
    }

    public function test_removed_size_is_deactivated_and_comes_back_with_the_same_code()
    {
        $this->save($this->color('Nero', ['41', '42']));
        $code = Variant::query()->where('size_id', $this->sizes['42'])->firstOrFail()->qr_code;

        $this->save($this->color('Nero', ['41'], 'Nero'))->assertSessionHasNoErrors();
        $this->assertFalse(Variant::query()->where('qr_code', $code)->firstOrFail()->active);

        $this->save($this->color('Nero', ['41', '42'], 'Nero'))->assertSessionHasNoErrors();
        $this->assertTrue(Variant::query()->where('qr_code', $code)->firstOrFail()->active);
        $this->assertDatabaseCount('variants', 2);
    }

    public function test_renamed_color_keeps_its_codes()
    {
        $this->save($this->color('Nreo', ['41']));
        $code = Variant::query()->firstOrFail()->qr_code;

        $this->save($this->color('Nero', ['41', '42'], 'Nreo'))->assertSessionHasNoErrors();

        $this->assertSame('Nero', Variant::query()->where('qr_code', $code)->firstOrFail()->color);
        $this->assertSame(['Nero', 'Nero'], Variant::query()->pluck('color')->all());
    }

    public function test_repeated_empty_or_foreign_data_is_refused()
    {
        $this->save()->assertSessionHasErrors('colors');
        $this->save($this->color('', ['41']))->assertSessionHasErrors('colors.0.name');
        $this->save($this->color('Nero', []))->assertSessionHasErrors('colors.0.size_ids');
        $this->save($this->color('Blé', ['41']), $this->color('ble', ['42']))->assertSessionHasErrors('colors.1.name');
        $this->save($this->color('Nero', ['41'], 'Mai salvato'))->assertSessionHasErrors('colors.0.original');

        $letter = SizeSystem::query()->where('name', 'XS-XXL')->firstOrFail()->sizes->firstOrFail();
        $this->save(['original' => null, 'name' => 'Nero', 'size_ids' => [$letter->id]])
            ->assertSessionHasErrors('colors.0.size_ids.0');

        $this->assertDatabaseCount('variants', 0);
    }

    public function test_color_cannot_take_the_name_of_another_saved_color()
    {
        $this->save($this->color('Nero', ['41']), $this->color('Bianco', ['41']));

        $this->save($this->color('Nero', ['42']))->assertSessionHasErrors('colors.0.name');
        $this->save($this->color('bianco', ['41'], 'Nero'))->assertSessionHasErrors('colors.0.name');
        $this->save($this->color('NERO', ['41'], 'Nero'))->assertSessionHasNoErrors();
    }

    public function test_used_sizes_and_size_systems_are_locked()
    {
        $this->save($this->color('Nero', ['42']));
        $category = $this->product->category;
        $system = $category->sizeSystem;
        $letters = SizeSystem::query()->where('name', 'XS-XXL')->firstOrFail();

        $this->put(route('size-systems.update', $system), ['name' => $system->name, 'sizes' => "41\n43"])
            ->assertSessionHasErrors('sizes');
        $this->put(route('size-systems.update', $system), ['name' => $system->name, 'sizes' => "41\n42"])
            ->assertSessionHasNoErrors();

        $this->put(route('categories.update', $category), [
            'name' => $category->name, 'parent_id' => '', 'size_system_id' => $letters->id,
        ])->assertSessionHasErrors('size_system_id');

        $data = [
            'name' => 'Runner', 'brand_id' => $this->product->brand_id, 'base_price' => '10', 'vat_rate' => 22, 'active' => true,
        ];
        $shirts = Category::factory()->create(['size_system_id' => $letters->id]);
        $this->put(route('products.update', $this->product), [...$data, 'category_id' => $shirts->id])
            ->assertSessionHasErrors('category_id');
        $this->put(route('products.update', $this->product), [...$data, 'category_id' => Category::factory()->create()->id])
            ->assertSessionHasNoErrors();
    }

    public function test_seller_cannot_open_or_change_the_grid()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('products.variants.edit', $this->product))->assertForbidden();
        $this->save($this->color('Nero', ['41']))->assertForbidden();
        $this->assertDatabaseCount('variants', 0);
    }
}
