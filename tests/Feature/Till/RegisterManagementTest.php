<?php

namespace Tests\Feature\Till;

use App\Enums\CartStatus;
use App\Enums\PrinterType;
use App\Http\Controllers\Till\TillController;
use App\Models\Cart;
use App\Models\Printer;
use App\Models\Register;
use App\Models\User;
use App\Models\Variant;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegisterManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    private function printer(PrinterType $type): Printer
    {
        return Printer::query()->where('type', $type)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function data(array $changes = []): array
    {
        return ['name' => 'Cassa 3', 'receipt_printer_id' => null, 'invoice_printer_id' => null, 'active' => true, ...$changes];
    }

    public function test_the_migration_creates_two_registers_with_their_printers()
    {
        $this->get(route('registers.index'))->assertInertia(fn (Assert $page) => $page
            ->component('registers/index')
            ->has('registers', 2)
            ->where('registers.0.name', 'Cassa 1')
            ->where('registers.1.name', 'Cassa 2')
            ->where('registers.1.receipt_printer.name', 'Ricevute')
            ->where('registers.1.invoice_printer.name', 'Fatture'));
    }

    public function test_a_register_is_created_changed_and_disabled_but_never_deleted()
    {
        $receipts = $this->printer(PrinterType::Receipts);

        $this->post(route('registers.store'), $this->data(['receipt_printer_id' => $receipts->id]))
            ->assertSessionHasNoErrors()->assertRedirect(route('registers.index'));
        $register = Register::query()->latest('id')->firstOrFail();
        $this->assertSame($receipts->id, $register->receipt_printer_id);

        $this->get(route('registers.edit', $register))->assertOk();
        $this->put(route('registers.update', $register), $this->data(['name' => 'Ingresso', 'active' => false]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('registers', ['id' => $register->id, 'name' => 'Ingresso', 'receipt_printer_id' => null, 'active' => false]);
        $this->assertFalse(Route::has('registers.destroy'));
    }

    public function test_wrong_registers_are_refused()
    {
        $labels = $this->printer(PrinterType::Labels);
        $invoices = $this->printer(PrinterType::Invoices);

        $this->post(route('registers.store'), $this->data(['name' => 'Cassa 1']))->assertSessionHasErrors('name');
        $this->post(route('registers.store'), $this->data(['receipt_printer_id' => $labels->id]))->assertSessionHasErrors('receipt_printer_id');
        $this->post(route('registers.store'), $this->data(['receipt_printer_id' => $invoices->id]))->assertSessionHasErrors('receipt_printer_id');
        $this->post(route('registers.store'), $this->data(['invoice_printer_id' => 999]))->assertSessionHasErrors('invoice_printer_id');

        $this->assertDatabaseCount('registers', 2);
    }

    public function test_a_disabled_printer_can_only_be_kept()
    {
        $receipts = $this->printer(PrinterType::Receipts);
        $receipts->update(['active' => false]);
        $register = Register::query()->firstOrFail();

        $this->put(route('registers.update', $register), $this->data(['receipt_printer_id' => $receipts->id]))->assertSessionHasNoErrors();
        $this->post(route('registers.store'), $this->data(['name' => 'Altra', 'receipt_printer_id' => $receipts->id]))->assertSessionHasErrors('receipt_printer_id');
    }

    public function test_disabling_a_register_suspends_its_cart_and_the_device_chooses_again()
    {
        $register = Register::query()->firstOrFail();
        $seller = User::factory()->create();
        $variant = Variant::factory()->create();
        app(CartService::class)->add($register, $variant, $seller);

        $this->put(route('registers.update', $register), $this->data(['name' => 'Cassa 1', 'active' => false]))->assertSessionHasNoErrors();

        $cart = Cart::query()->sole();
        $this->assertSame(CartStatus::Suspended, $cart->status);
        $this->assertSame($seller->id, $cart->user_id);

        $this->actingAs($seller)->withCookie(TillController::COOKIE, (string) $register->id)
            ->get(route('till.show'))
            ->assertInertia(fn (Assert $page) => $page->where('register', null)->has('registers', 1));
        $this->postJson(route('till.cart.add', [$register, $variant]))
            ->assertConflict()
            ->assertJsonPath('message', 'Cassa 1 è disattivata: scegli un\'altra cassa.');
        $this->post(route('till.choose'), ['register_id' => $register->id])->assertSessionHasErrors('register_id');
    }

    public function test_sellers_cannot_manage_registers()
    {
        $register = Register::query()->firstOrFail();
        $this->actingAs(User::factory()->create());

        foreach ([route('registers.index'), route('registers.create'), route('registers.edit', $register)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('registers.store'), $this->data())->assertForbidden();
        $this->put(route('registers.update', $register), $this->data())->assertForbidden();
    }
}
