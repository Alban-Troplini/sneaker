<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\SizeSystem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @return array<string, mixed>
     */
    private function data(string $name, ?Category $parent = null): array
    {
        return [
            'name' => $name,
            'parent_id' => $parent->id ?? '',
            'size_system_id' => SizeSystem::query()->firstOrFail()->id,
        ];
    }

    public function test_subcategories_are_listed_with_their_path()
    {
        $this->post(route('categories.store'), $this->data('Scarpe'))->assertSessionHasNoErrors();
        $shoes = Category::query()->firstOrFail();
        $this->post(route('categories.store'), $this->data('Running', $shoes))->assertSessionHasNoErrors();

        $this->get(route('categories.index'))->assertInertia(fn (Assert $page) => $page
            ->component('categories/index')
            ->where('categories.0.path', 'Scarpe')
            ->where('categories.1.path', 'Scarpe / Running'),
        );
        $this->get(route('categories.create'))->assertOk();
    }

    public function test_name_is_unique_only_within_the_same_parent()
    {
        $shoes = Category::factory()->create(['name' => 'Scarpe']);
        Category::factory()->create(['name' => 'Uomo', 'parent_id' => $shoes->id]);
        $shirts = Category::factory()->create(['name' => 'Maglie']);

        $this->post(route('categories.store'), $this->data('Scarpe'))->assertSessionHasErrors('name');
        $this->post(route('categories.store'), $this->data('Uomo', $shoes))->assertSessionHasErrors('name');
        $this->post(route('categories.store'), $this->data('Uomo', $shirts))->assertSessionHasNoErrors();
        $this->put(route('categories.update', $shoes), $this->data('Scarpe'))->assertSessionHasNoErrors();
    }

    public function test_category_cannot_go_inside_its_own_branch()
    {
        $shoes = Category::factory()->create();
        $running = Category::factory()->create(['parent_id' => $shoes->id]);
        $trail = Category::factory()->create(['parent_id' => $running->id]);

        foreach ([$shoes, $running, $trail] as $parent) {
            $this->put(route('categories.update', $shoes), $this->data('Scarpe', $parent))
                ->assertSessionHasErrors('parent_id');
        }

        $this->get(route('categories.edit', $shoes))->assertInertia(fn (Assert $page) => $page->has('parents', 0));
        $this->assertNull($shoes->refresh()->parent_id);
    }

    public function test_only_empty_categories_can_be_deleted()
    {
        $shoes = Category::factory()->create();
        $running = Category::factory()->create(['parent_id' => $shoes->id]);
        $product = Product::factory()->for($running)->create();

        $this->delete(route('categories.destroy', $shoes));
        $this->delete(route('categories.destroy', $running));
        $this->assertDatabaseCount('categories', 2);

        // I prodotti non si eliminano: la categoria si svuota spostandoli.
        $product->category()->associate(Category::factory()->create())->save();
        $this->delete(route('categories.destroy', $running))->assertRedirect(route('categories.index'));
        $this->delete(route('categories.destroy', $shoes));
        $this->assertSame([$product->category_id], Category::query()->pluck('id')->all());
    }
}
