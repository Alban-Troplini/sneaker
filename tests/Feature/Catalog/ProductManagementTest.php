<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SizeSystem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    /** Un PNG vero di un pixel: così i test non hanno bisogno dell'estensione GD. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Product::PHOTO_DISK);
        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function data(array $changes = []): array
    {
        return [
            'name' => 'Runner X',
            'brand_id' => $changes['brand_id'] ?? Brand::factory()->create()->id,
            'category_id' => $changes['category_id'] ?? Category::factory()->create()->id,
            'season' => '',
            'materials' => '',
            'description' => '',
            'base_price' => '129,90',
            'vat_rate' => '22',
            'active' => '1',
            ...$changes,
        ];
    }

    private function photo(): UploadedFile
    {
        return $this->upload('foto.png', (string) base64_decode(self::PNG));
    }

    /**
     * Un file vero e non un `fake()`, che ricava il tipo dal nome senza guardare il contenuto.
     */
    private function upload(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, $name, test: true);
    }

    public function test_a_shoe_and_a_shirt_have_different_sizes()
    {
        foreach (['Scarpe' => 'Scarpe EU', 'Maglie' => 'XS-XXL'] as $category => $sizes) {
            $this->post(route('categories.store'), [
                'name' => $category,
                'parent_id' => '',
                'size_system_id' => SizeSystem::query()->where('name', $sizes)->firstOrFail()->id,
            ])->assertSessionHasNoErrors();
        }

        foreach (['Runner X' => 'Scarpe', 'Maglia Basic' => 'Maglie'] as $name => $category) {
            $this->post(route('products.store'), $this->data([
                'name' => $name,
                'category_id' => Category::query()->where('name', $category)->firstOrFail()->id,
            ]))->assertSessionHasNoErrors()->assertRedirect(route('products.variants.edit', Product::query()->where('name', $name)->firstOrFail()));
        }

        $shoe = Product::query()->where('name', 'Runner X')->firstOrFail();
        $shirt = Product::query()->where('name', 'Maglia Basic')->firstOrFail();

        $this->assertContains('42', $shoe->category->sizeSystem->sizes->pluck('value'));
        $this->assertSame(['XS', 'S', 'M', 'L', 'XL', 'XXL'], $shirt->category->sizeSystem->sizes->pluck('value')->all());
        $this->assertSame(12990, $shoe->base_price_cents);
        $this->assertSame(22, $shoe->vat_rate);
        $this->assertNull($shoe->season);
    }

    public function test_invalid_data_is_refused()
    {
        $this->post(route('products.store'), [])
            ->assertSessionHasErrors(['name', 'brand_id', 'category_id', 'base_price', 'vat_rate', 'active']);

        foreach (['gratis', '0', '-10', '12,345', '100000'] as $price) {
            $this->post(route('products.store'), $this->data(['base_price' => $price]))
                ->assertSessionHasErrors('base_price');
        }

        $this->post(route('products.store'), $this->data(['vat_rate' => '21']))->assertSessionHasErrors('vat_rate');
        $this->post(route('products.store'), $this->data(['brand_id' => 999]))->assertSessionHasErrors('brand_id');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_is_updated_and_can_be_deactivated()
    {
        $product = Product::factory()->create();

        $this->get(route('products.edit', $product))->assertInertia(fn (Assert $page) => $page
            ->component('products/form')
            ->where('product.id', $product->id)
            ->where('product.photo_url', null),
        );

        $this->put(route('products.update', $product), $this->data([
            'name' => 'Runner Y',
            'base_price' => '99,00',
            'active' => '0',
        ]))->assertSessionHasNoErrors();

        $product->refresh();

        $this->assertSame('Runner Y', $product->name);
        $this->assertSame(9900, $product->base_price_cents);
        $this->assertFalse($product->active);
    }

    public function test_photo_is_saved_replaced_and_removed()
    {
        $disk = Storage::disk(Product::PHOTO_DISK);

        $this->post(route('products.store'), $this->data(['photo' => $this->photo()]))->assertSessionHasNoErrors();
        $product = Product::query()->firstOrFail();
        $first = (string) $product->image_path;
        $firstUrl = $product->photoUrl();
        $disk->assertExists($first);

        // Senza una foto nuova resta quella di prima.
        $this->put(route('products.update', $product), $this->data())->assertSessionHasNoErrors();
        $this->assertSame($first, $product->refresh()->image_path);

        $this->put(route('products.update', $product), $this->data(['photo' => $this->photo()]))->assertSessionHasNoErrors();
        $second = (string) $product->refresh()->image_path;
        $disk->assertMissing($first);
        $disk->assertExists($second);
        $this->assertNotSame($firstUrl, $product->photoUrl());

        $this->put(route('products.update', $product), $this->data(['remove_photo' => '1']))->assertSessionHasNoErrors();
        $this->assertNull($product->refresh()->image_path);
        $disk->assertMissing($second);
    }

    public function test_only_images_within_the_limit_are_accepted()
    {
        $script = $this->upload('foto.jpg', '<?php echo 1;');
        $svg = $this->upload('foto.png', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $heavy = $this->upload('foto.png', base64_decode(self::PNG).str_repeat("\0", 2048 * 1024));

        foreach ([$script, $svg, $heavy] as $file) {
            $this->post(route('products.store'), $this->data(['photo' => $file]))->assertSessionHasErrors('photo');
        }

        $this->assertSame([], Storage::disk(Product::PHOTO_DISK)->allFiles());
    }

    public function test_photo_is_visible_to_sellers_but_not_to_guests()
    {
        $this->post(route('products.store'), $this->data(['photo' => $this->photo()]));
        $product = Product::query()->firstOrFail();
        $url = (string) $product->photoUrl();

        $this->actingAs(User::factory()->create())
            ->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->get(route('products.photo', Product::factory()->create()))->assertNotFound();

        $this->app['auth']->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_products_are_searched_by_words_in_name_and_brand()
    {
        $nike = Brand::factory()->create(['name' => 'Nike']);
        Product::factory()->for($nike)->create(['name' => 'Air Max']);
        Product::factory()->for($nike)->create(['name' => 'Court']);
        Product::factory()->create(['name' => 'Air Basic']);

        $this->get(route('products.index', ['cerca' => 'nike air']))->assertInertia(fn (Assert $page) => $page
            ->has('products', 1)
            ->where('products.0.name', 'Air Max'),
        );
    }

    public function test_category_filter_includes_subcategories()
    {
        $shoes = Category::factory()->create(['name' => 'Scarpe']);
        $running = Category::factory()->create(['name' => 'Running', 'parent_id' => $shoes->id]);
        Product::factory()->for($running)->create();
        Product::factory()->create();

        $this->get(route('products.index', ['categoria' => $shoes->id]))->assertInertia(fn (Assert $page) => $page
            ->has('products', 1)
            ->where('products.0.category', 'Scarpe / Running'),
        );
    }

    public function test_list_is_paginated_with_inactive_products_last_and_keeps_the_filters()
    {
        $brand = Brand::factory()->create();
        $category = Category::factory()->create();
        Product::factory()->for($brand)->for($category)->inactive()->create(['name' => 'AAA prova']);
        Product::factory()->for($brand)->for($category)->count(25)->sequence(
            fn ($sequence) => ['name' => "prova {$sequence->index}"],
        )->create();

        $this->get(route('products.index', ['cerca' => 'prova']))->assertInertia(fn (Assert $page) => $page
            ->has('products', 25)
            ->where('products.0.active', true)
            ->where('pagination.total', 26)
            ->where('pagination.next_url', fn (string $url) => str_contains($url, 'cerca=prova')),
        );
        $this->get(route('products.index', ['cerca' => 'prova', 'page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->has('products', 1)
            ->where('products.0.name', 'AAA prova'),
        );
    }

    public function test_products_cannot_be_deleted()
    {
        $this->delete(route('products.edit', Product::factory()->create()))->assertMethodNotAllowed();
    }
}
