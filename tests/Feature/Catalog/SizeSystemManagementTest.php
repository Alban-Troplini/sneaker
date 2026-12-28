<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\Size;
use App\Models\SizeSystem;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SizeSystemManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_size_systems_of_the_specifications_are_ready()
    {
        $this->assertEqualsCanonicalizing(
            ['Scarpe EU', 'Scarpe US', 'Scarpe bambino EU', 'Scarpe UK', 'XS-XXL', 'Numeriche', 'Taglia unica'],
            SizeSystem::query()->pluck('name')->all(),
        );
        $this->assertSame(
            ['3', '3.5', '4'],
            SizeSystem::query()->where('name', 'Scarpe US')->firstOrFail()->sizes->take(3)->pluck('value')->all(),
        );

        $this->get(route('size-systems.index'))->assertInertia(fn (Assert $page) => $page
            ->component('size-systems/index')
            ->has('sizeSystems', 7),
        );
        $this->get(route('size-systems.create'))->assertOk();
    }

    public function test_sizes_are_written_one_per_line()
    {
        $this->post(route('size-systems.store'), [
            'name' => 'Calze',
            'sizes' => "35/38\r\n\r\n 39/42 \n43/46\n",
        ])->assertSessionHasNoErrors();

        $system = SizeSystem::query()->where('name', 'Calze')->firstOrFail();

        $this->assertSame(['35/38', '39/42', '43/46'], $system->sizes->pluck('value')->all());
    }

    public function test_empty_repeated_or_long_sizes_are_refused()
    {
        $this->post(route('size-systems.store'), ['name' => 'Vuoto', 'sizes' => " \n "])->assertSessionHasErrors('sizes');
        $this->post(route('size-systems.store'), ['name' => 'Doppio', 'sizes' => "S\nM\ns"])->assertSessionHasErrors();
        $this->post(route('size-systems.store'), ['name' => 'Lungo', 'sizes' => str_repeat('X', 21)])->assertSessionHasErrors();
        $this->post(route('size-systems.store'), ['name' => 'XS-XXL', 'sizes' => 'S'])->assertSessionHasErrors('name');

        $this->assertDatabaseCount('size_systems', 7);
    }

    public function test_sizes_kept_on_update_keep_their_id()
    {
        $system = SizeSystem::query()->where('name', 'XS-XXL')->firstOrFail();
        $ids = $system->sizes->pluck('id', 'value');

        $this->put(route('size-systems.update', $system), [
            'name' => 'Lettere',
            'sizes' => "3XL\nxl\nL\nM\nS",
        ])->assertSessionHasNoErrors();

        $sizes = $system->refresh()->sizes;

        $this->assertSame('Lettere', $system->name);
        $this->assertSame(['3XL', 'xl', 'L', 'M', 'S'], $sizes->pluck('value')->all());
        $this->assertSame($ids['XL'], $sizes->firstWhere('value', 'xl')?->id);
        $this->assertSame($ids['M'], $sizes->firstWhere('value', 'M')?->id);
        $this->assertNull(Size::query()->find($ids['XXL']));
    }

    public function test_system_used_by_a_category_cannot_be_deleted()
    {
        $category = Category::factory()->create();
        $system = $category->sizeSystem;

        $this->delete(route('size-systems.destroy', $system));
        $this->assertModelExists($system);

        $category->delete();
        $this->delete(route('size-systems.destroy', $system))->assertRedirect(route('size-systems.index'));
        $this->assertModelMissing($system);
        $this->assertDatabaseMissing('sizes', ['size_system_id' => $system->id]);
    }

    public function test_kids_shoes_have_their_own_list_up_to_38()
    {
        $kids = SizeSystem::query()->where('name', 'Scarpe bambino EU')->firstOrFail();

        $this->assertSame(array_map(strval(...), range(16, 38)), $kids->sizes->pluck('value')->all());
    }

    public function test_eu_shoes_go_from_36_to_50()
    {
        $shoes = SizeSystem::query()->where('name', 'Scarpe EU')->firstOrFail();

        $this->assertSame(array_map(strval(...), range(36, 50)), $shoes->sizes->pluck('value')->all());
    }

    public function test_the_migration_keeps_small_sizes_already_used_by_a_variant()
    {
        $migration = require database_path('migrations/2026_12_31_100300_start_eu_shoe_sizes_from_36.php');
        $shoes = SizeSystem::query()->where('name', 'Scarpe EU')->firstOrFail();
        $ids = $shoes->sizes->pluck('id', 'value');

        $migration->down();
        $this->assertSame(array_map(strval(...), range(16, 50)), $shoes->sizes()->pluck('value')->all());

        $product = Product::factory()->for(Category::factory()->state(['size_system_id' => $shoes->id]))->create();
        $used = $shoes->sizes()->where('value', '35')->firstOrFail();
        Variant::factory()->for($product)->create(['size_id' => $used->id]);
        $migration->up();

        $sizes = $shoes->sizes()->get();
        $this->assertSame(array_map(strval(...), range(35, 50)), $sizes->pluck('value')->all());
        $this->assertSame($ids['36'], $sizes->firstWhere('value', '36')?->id);
    }
}
