<?php

namespace Tests\Feature\Suppliers;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SupplierManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_and_updates_a_supplier()
    {
        $this->actingAs(User::factory()->admin()->create());

        $data = [
            'name' => 'Calzaturificio Rossi',
            'vat_number' => '01234567890',
            'email' => 'ordini@example.com',
            'phone' => '0733 123456',
            'terms' => 'Pagamento a 60 giorni',
            'active' => true,
        ];
        $this->post(route('suppliers.store'), $data)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('suppliers.index'));
        $supplier = Supplier::query()->sole();
        $this->assertDatabaseHas('suppliers', $data);

        $this->put(route('suppliers.update', $supplier), ['name' => 'Rossi', 'email' => '', 'active' => false])
            ->assertSessionHasNoErrors();
        $this->assertSame('Rossi', $supplier->refresh()->name);
        $this->assertNull($supplier->email);
        $this->assertFalse($supplier->active);
    }

    public function test_only_the_name_is_required_and_it_is_unique()
    {
        $this->actingAs(User::factory()->admin()->create());
        $supplier = Supplier::factory()->create(['name' => 'Rossi']);

        $this->post(route('suppliers.store'), ['name' => '', 'active' => true])->assertSessionHasErrors('name');
        $this->post(route('suppliers.store'), ['name' => 'Rossi', 'active' => true])->assertSessionHasErrors('name');
        $this->post(route('suppliers.store'), ['name' => 'Bianchi', 'email' => 'no', 'active' => true])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('suppliers', 1);

        $this->post(route('suppliers.store'), ['name' => 'Bianchi', 'active' => true])->assertSessionHasNoErrors();
        $this->put(route('suppliers.update', $supplier), ['name' => 'Rossi', 'active' => true])->assertSessionHasNoErrors();
    }

    public function test_active_suppliers_are_listed_first()
    {
        Supplier::factory()->inactive()->create(['name' => 'Alfa']);
        Supplier::factory()->create(['name' => 'Beta']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('suppliers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('suppliers/index')
                ->where('suppliers.0.name', 'Beta')
                ->where('suppliers.0.products_count', 0)
                ->where('suppliers.1.name', 'Alfa'),
            );
    }
}
