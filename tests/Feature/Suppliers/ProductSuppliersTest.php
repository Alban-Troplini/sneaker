<?php

namespace Tests\Feature\Suppliers;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductSuppliersTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Supplier $rossi;

    private Supplier $bianchi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
        $this->product = Product::factory()->create();
        $this->rossi = Supplier::factory()->create(['name' => 'Rossi']);
        $this->bianchi = Supplier::factory()->create(['name' => 'Bianchi']);
    }

    /**
     * @param  array<string, mixed>  ...$rows
     */
    private function save(array ...$rows): TestResponse
    {
        return $this->put(route('products.suppliers.update', $this->product), ['suppliers' => $rows]);
    }

    public function test_costs_of_two_suppliers_are_compared()
    {
        $this->save(
            ['supplier_id' => $this->bianchi->id, 'supplier_code' => 'B-77', 'last_cost' => '1.045,50', 'lead_days' => '3', 'min_qty' => '6'],
            ['supplier_id' => $this->rossi->id, 'supplier_code' => 'RS/100', 'last_cost' => '1042', 'lead_days' => '10', 'min_qty' => '12'],
        )->assertSessionHasNoErrors()->assertRedirect(route('products.suppliers.edit', $this->product));

        $this->get(route('products.suppliers.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->component('products/suppliers')
            ->where('product.vat_rate', 22)
            ->has('offers', 2)
            ->where('offers.0', [
                'supplier_id' => $this->rossi->id,
                'name' => 'Rossi',
                'active' => true,
                'supplier_code' => 'RS/100',
                'last_cost_cents' => 104200,
                'difference_cents' => 0,
                'lead_days' => 10,
                'min_qty' => 12,
            ])
            ->where('offers.1.name', 'Bianchi')
            ->where('offers.1.last_cost_cents', 104550)
            ->where('offers.1.difference_cents', 350),
        );
    }

    public function test_inactive_suppliers_and_missing_costs_stay_out_of_the_comparison()
    {
        $verdi = Supplier::factory()->create(['name' => 'Verdi']);
        $this->save(
            ['supplier_id' => $this->rossi->id, 'last_cost' => '10'],
            ['supplier_id' => $verdi->id],
            ['supplier_id' => $this->bianchi->id, 'last_cost' => '20'],
        )->assertSessionHasNoErrors();
        $this->rossi->update(['active' => false]);

        $this->get(route('products.suppliers.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->where('offers.0.name', 'Bianchi')
            ->where('offers.0.difference_cents', 0)
            ->where('offers.1.name', 'Verdi')
            ->where('offers.1.last_cost_cents', null)
            ->where('offers.1.difference_cents', null)
            ->where('offers.2.name', 'Rossi')
            ->where('offers.2.last_cost_cents', 1000)
            ->where('offers.2.difference_cents', null),
        );
    }

    public function test_saving_updates_the_costs_and_removes_missing_suppliers()
    {
        $other = Product::factory()->create();
        $other->suppliers()->attach($this->rossi, ['last_cost_cents' => 500]);
        $this->save(['supplier_id' => $this->rossi->id, 'last_cost' => '40'], ['supplier_id' => $this->bianchi->id, 'last_cost' => '45']);

        $this->save(['supplier_id' => $this->bianchi->id, 'last_cost' => '43,50'])->assertSessionHasNoErrors();
        $this->assertSame([$this->bianchi->id => 4350], $this->product->suppliers()->pluck('last_cost_cents', 'suppliers.id')->all());

        $this->save()->assertSessionHasNoErrors();
        $this->assertSame(0, $this->product->suppliers()->count());
        $this->assertSame(1, $other->suppliers()->count());
    }

    public function test_wrong_values_are_refused()
    {
        $id = $this->rossi->id;

        $this->save(['supplier_id' => ''])->assertSessionHasErrors('suppliers.0.supplier_id');
        $this->save(['supplier_id' => 999])->assertSessionHasErrors('suppliers.0.supplier_id');
        $this->save(['supplier_id' => $id], ['supplier_id' => $id])->assertSessionHasErrors('suppliers.1.supplier_id');
        $this->save(['supplier_id' => $id, 'last_cost' => 'gratis'])
            ->assertSessionHasErrors(['suppliers.0.last_cost' => 'Scrivi il costo in euro, per esempio 129,90.']);
        $this->save(['supplier_id' => $id, 'last_cost' => '0'])->assertSessionHasErrors('suppliers.0.last_cost');
        $this->save(['supplier_id' => $id, 'lead_days' => '-1'])->assertSessionHasErrors('suppliers.0.lead_days');
        $this->save(['supplier_id' => $id, 'min_qty' => '0'])->assertSessionHasErrors('suppliers.0.min_qty');

        $this->assertDatabaseCount('product_supplier', 0);
    }

    public function test_inactive_supplier_stays_where_it_is_but_cannot_be_added()
    {
        $this->product->suppliers()->attach($this->rossi);
        $this->rossi->update(['active' => false]);
        $this->bianchi->update(['active' => false]);

        $this->get(route('products.suppliers.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->has('suppliers', 1)
            ->where('suppliers.0.name', 'Rossi'),
        );
        $this->save(['supplier_id' => $this->rossi->id, 'last_cost' => '9'])->assertSessionHasNoErrors();
        $this->save(['supplier_id' => $this->bianchi->id])->assertSessionHasErrors('suppliers.0.supplier_id');
    }

    public function test_seller_never_sees_suppliers_and_costs()
    {
        $this->product->suppliers()->attach($this->rossi, ['supplier_code' => 'SEGRETO', 'last_cost_cents' => 4321]);
        // Un nome che i dati casuali dei test non possono generare.
        $this->rossi->update(['name' => 'Fornitore Nascosto']);
        $variant = Variant::factory()->for($this->product)->create();
        $this->actingAs(User::factory()->create());

        $this->get(route('suppliers.index'))->assertForbidden();
        $this->get(route('suppliers.create'))->assertForbidden();
        $this->get(route('suppliers.edit', $this->rossi))->assertForbidden();
        $this->post(route('suppliers.store'), ['name' => 'Intruso', 'active' => true])->assertForbidden();
        $this->put(route('suppliers.update', $this->rossi), ['name' => 'Intruso', 'active' => true])->assertForbidden();
        $this->get(route('products.suppliers.edit', $this->product))->assertForbidden();
        $this->save()->assertForbidden();

        $this->assertSame(1, $this->product->suppliers()->count());
        $this->get(route('articles.show', $variant))
            ->assertOk()
            ->assertDontSee('SEGRETO')
            ->assertDontSee('4321')
            ->assertDontSee('Fornitore Nascosto');
    }

    public function test_guests_are_sent_to_the_login()
    {
        auth()->logout();

        $this->get(route('suppliers.index'))->assertRedirect(route('login'));
        $this->get(route('products.suppliers.edit', $this->product))->assertRedirect(route('login'));
    }
}
