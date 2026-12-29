<?php

namespace Tests\Feature\Till;

use App\Enums\LocationType;
use App\Enums\MovementReason;
use App\Models\Cart;
use App\Models\Location;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Register;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use LogicException;
use RuntimeException;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class SaleTest extends TestCase
{
    use ChecksStock, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $seller;

    private User $admin;

    private Register $one;

    private Register $two;

    private Variant $shoe;

    private Variant $sock;

    private Location $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::factory()->create(['name' => 'Giulia']);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->seller);
        [$this->one, $this->two] = Register::query()->orderBy('id')->get()->all();
        $this->shop = Location::ofType(LocationType::Shop);
        $this->shoe = Variant::factory()->for(Product::factory()->create(['name' => 'Runner', 'base_price_cents' => 8990]))->create();
        $this->sock = Variant::factory()->for(Product::factory()->create(['name' => 'Calza', 'base_price_cents' => 750, 'vat_rate' => 10]))->create();
        $this->addStock($this->shoe, $this->shop, 5);
        $this->addStock($this->sock, $this->shop, 5);
    }

    private function assertNothingSold(): void
    {
        foreach (['sales', 'sale_lines', 'payments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }

        $this->assertSame(0, StockMovement::query()->where('reason', MovementReason::Sale)->count());
        $this->assertSame([], $this->waitingFiles());
        $this->assertStockMatchesMovements();
    }

    public function test_a_cash_sale_saves_everything_and_empties_the_cart()
    {
        $this->shoe->forceFill(['avg_cost' => '43.2100'])->save();
        $session = $this->openTill($this->one, $this->admin);
        $this->fill($this->one, $this->shoe, 2);
        $this->fill($this->one, $this->sock);

        $this->sell($this->one, $this->payment($this->one, ['cash_received_cents' => 20000]))
            ->assertOk()
            ->assertJsonPath('sale.total_cents', 18730)
            ->assertJsonPath('sale.change_cents', 1270)
            ->assertJsonPath('receipt.problem', null)
            ->assertJsonPath('state.cart', null)
            ->assertJsonPath('state.session.expected_cents', 28730);

        $sale = Sale::query()->sole();
        $this->assertSame('S'.str_pad((string) $sale->id, 8, '0', STR_PAD_LEFT), $sale->code);
        $this->assertSame([$session->id, $this->seller->id, 18730, 20000], [$sale->register_session_id, $sale->user_id, $sale->total_cents, $sale->cash_received_cents]);
        $this->assertDatabaseHas('sale_lines', [
            'sale_id' => $sale->id, 'variant_id' => $this->shoe->id, 'qty' => 2, 'list_price_cents' => 8990,
            'unit_price_cents' => 8990, 'vat_rate' => 22, 'stock_anomaly' => false, 'inactive' => false,
        ]);
        $this->assertSame('43.2100', SaleLine::query()->where('variant_id', $this->shoe->id)->sole()->unit_cost);
        $this->assertDatabaseHas('sale_lines', ['variant_id' => $this->sock->id, 'vat_rate' => 10]);
        // Si salva l'incassato, non i 200 euro ricevuti.
        $this->assertSame([['contanti', 18730]], Payment::query()->get()->map(fn (Payment $row) => [$row->method->value, $row->amount_cents])->all());
        $this->assertSame([3, 4], [$this->stock($this->shoe, $this->shop), $this->stock($this->sock, $this->shop)]);
        $movement = StockMovement::query()->where('variant_id', $this->shoe->id)->where('reason', MovementReason::Sale)->sole();
        $this->assertTrue($movement->source?->is($sale));
        $this->assertSame([-2, $this->seller->id], [$movement->qty, $movement->user_id]);
        $this->assertDatabaseCount('carts', 0);
        $this->assertStockMatchesMovements();

        // La cassa è pronta per la vendita successiva.
        $this->fill($this->one, $this->sock);
        $this->sellCart($this->one);
        $this->assertDatabaseCount('sales', 2);
    }

    public function test_card_and_mixed_payments()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $card = $this->sellCart($this->one, ['card_cents' => 8990]);
        $this->assertNull($card->cash_received_cents);

        $this->fill($this->one, $this->shoe);
        $this->sell($this->one, $this->payment($this->one, ['card_cents' => 5000, 'cash_received_cents' => 4000]))
            ->assertJsonPath('sale.change_cents', 10)
            // Nel cassetto entra solo la parte in contanti.
            ->assertJsonPath('state.session.expected_cents', 10000 + 3990);

        $this->assertSame(
            [['carta', 8990], ['contanti', 3990], ['carta', 5000]],
            Payment::query()->orderBy('id')->get()->map(fn (Payment $row) => [$row->method->value, $row->amount_cents])->all(),
        );
    }

    public function test_payments_that_do_not_match_the_total_are_refused()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);

        foreach ([
            ['cash_cents' => 8989],
            ['cash_cents' => 8990, 'card_cents' => 1],
            ['cash_received_cents' => 8989],
            ['cash_received_cents' => null],
            ['cash_cents' => 9990, 'card_cents' => -1000],
            ['cash_cents' => '89,90'],
            ['client_uuid' => 'x'],
            ['cash_received_cents' => 10_000_000],
        ] as $wrong) {
            $this->sell($this->one, [...$this->payment($this->one), ...$wrong])->assertUnprocessable();
        }

        $this->assertNothingSold();
        $this->assertDatabaseCount('carts', 1);
    }

    public function test_a_closed_register_does_not_sell_but_keeps_the_cart()
    {
        $this->fill($this->one, $this->shoe);
        $this->openTill($this->two, $this->seller);

        $message = $this->sell($this->one, $this->payment($this->one))->assertUnprocessable()->json('message');

        $this->assertStringContainsString('Cassa 1 è chiusa', $message);
        $this->assertNothingSold();
        $this->assertSame(1, Cart::query()->sole()->lines()->count());
    }

    public function test_a_changed_price_has_to_be_confirmed()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $payment = $this->payment($this->one);
        app(PricingService::class)->setBasePrice($this->shoe->product, 7990, $this->admin);

        $this->sell($this->one, $payment)->assertUnprocessable()->assertJsonPath('changed', true);
        $this->assertNothingSold();

        $this->sell($this->one, [...$payment, 'total_cents' => 7990, 'cash_cents' => 7990])->assertOk()->assertJsonPath('sale.change_cents', 1000);
        $this->assertSame(7990, SaleLine::query()->sole()->unit_price_cents);
        // Il prezzo della vendita resta, anche se poi cambia ancora.
        app(PricingService::class)->setBasePrice($this->shoe->product, 9990, $this->admin);
        $this->assertSame(7990, SaleLine::query()->sole()->unit_price_cents);
    }

    public function test_a_cart_changed_by_another_device_has_to_be_confirmed()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $payment = $this->payment($this->one);
        $this->fill($this->one, $this->sock);

        $this->sell($this->one, $payment)->assertUnprocessable()->assertJsonPath('changed', true);

        // Un altro carrello, anche con lo stesso totale, non è quello mostrato.
        $this->deleteJson(route('till.cart.clear', $this->one));
        $this->fill($this->one, $this->shoe);
        $this->sell($this->one, [...$payment, 'cart_id' => $payment['cart_id'] + 100])->assertUnprocessable()->assertJsonPath('changed', true);
        $this->assertNothingSold();
    }

    public function test_the_same_request_sells_and_prints_only_once()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $payment = $this->payment($this->one, ['cash_received_cents' => 10000]);

        $first = $this->sell($this->one, $payment)->assertOk();
        // Il cliente dopo ha già un carrello: la ripetizione non lo tocca.
        $this->fill($this->one, $this->sock);
        $second = $this->sell($this->one, $payment)->assertOk();
        $this->sell($this->one, [...$payment, 'client_uuid' => strtoupper($payment['client_uuid'])])->assertOk();

        $this->assertSame($first->json('sale'), $second->json('sale'));
        $second->assertJsonPath('state.cart.pieces', 1);
        foreach (['sales', 'payments', 'print_jobs'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $this->assertSame(4, $this->stock($this->shoe, $this->shop));
    }

    public function test_an_empty_cart_is_not_sold()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $payment = $this->payment($this->one);
        $this->postJson(route('till.cart.suspend', $this->one));

        $this->sell($this->one, $payment)->assertUnprocessable()->assertJsonPath('message', "Il carrello è vuoto: non c'è niente da incassare.");
        $this->assertNothingSold();
    }

    public function test_missing_stock_does_not_stop_the_sale_and_marks_the_line()
    {
        $this->addStock($this->shoe, Location::ofType(LocationType::Warehouse), 10);
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe, 7);
        $this->fill($this->one, $this->sock, 5);

        $this->sellCart($this->one);

        $this->assertTrue(SaleLine::query()->where('variant_id', $this->shoe->id)->sole()->stock_anomaly);
        // L'ultimo pezzo che c'è davvero non è un'anomalia.
        $this->assertFalse(SaleLine::query()->where('variant_id', $this->sock->id)->sole()->stock_anomaly);
        $this->assertSame([-2, 0], [$this->stock($this->shoe, $this->shop), $this->stock($this->sock, $this->shop)]);
        $this->assertStockMatchesMovements();
    }

    public function test_an_article_disabled_in_the_cart_is_sold_and_the_sale_records_it()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $this->fill($this->one, $this->sock);
        $this->shoe->product->update(['active' => false]);

        $sale = $this->sellCart($this->one);

        $this->assertTrue(SaleLine::query()->where('variant_id', $this->shoe->id)->sole()->inactive);
        $this->assertFalse(SaleLine::query()->where('variant_id', $this->sock->id)->sole()->inactive);
        $this->get(route('sales.show', $sale))->assertInertia(fn ($page) => $page->where('sale.lines.0.inactive', true)->where('sale.lines.1.inactive', false));
    }

    public function test_an_error_half_way_leaves_nothing_behind()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $payment = $this->payment($this->one);
        $this->partialMock(StockService::class, fn ($mock) => $mock->shouldReceive('move')->andThrow(new RuntimeException('Guasto')));

        $this->sell($this->one, $payment)->assertServerError();

        $this->assertNothingSold();
        $this->assertDatabaseCount('carts', 1);
    }

    public function test_a_sale_never_changes_and_is_never_deleted()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $sale = $this->sellCart($this->one);

        foreach ([$sale, $sale->lines()->sole(), $sale->payments()->sole()] as $record) {
            foreach ([fn () => $record->forceFill(['created_at' => now()->addDay()])->save(), fn () => $record->delete()] as $change) {
                try {
                    $change();
                    $this->fail('Doveva rifiutare.');
                } catch (LogicException) {
                }
            }
        }

        foreach (['sales.update', 'sales.destroy', 'sales.edit'] as $name) {
            $this->assertFalse(Route::has($name));
        }
    }

    public function test_two_registers_keep_their_own_accounts()
    {
        $this->openTill($this->one, $this->seller, 10000);
        $this->openTill($this->two, $this->admin, 5000);
        $this->fill($this->one, $this->shoe);
        $this->fill($this->two, $this->shoe, 2);

        $this->sellCart($this->one);
        $this->sellCart($this->two, ['card_cents' => 10000]);

        $this->getJson(route('till.cart.show', $this->one))->assertJsonPath('state.session.expected_cents', 18990);
        $this->getJson(route('till.cart.show', $this->two))->assertJsonPath('state.session.expected_cents', 12980);
        $this->assertSame((int) Sale::query()->sum('total_cents'), (int) Payment::query()->sum('amount_cents'));
        $this->assertSame(2, $this->stock($this->shoe, $this->shop));
        $this->assertStockMatchesMovements();
    }

    public function test_costs_never_reach_the_seller()
    {
        $this->shoe->forceFill(['avg_cost' => '43.2100'])->save();
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $sold = $this->sell($this->one, $this->payment($this->one));
        $sale = Sale::query()->sole();

        foreach ([$sold, $this->get(route('sales.index')), $this->get(route('sales.show', $sale))] as $response) {
            $response->assertOk();
            foreach (['43.21', '_cost', 'cost_', 'costs', 'margin', 'supplier'] as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent());
            }
        }
        $this->assertArrayNotHasKey('unit_cost', $sale->lines()->sole()->toArray());
    }

    public function test_selling_needs_the_permission()
    {
        $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $payment = $this->payment($this->one);
        Role::named(Role::SELLER)->update(['permissions' => ['stock.view']]);
        $this->actingAs($this->seller->fresh());

        $this->sell($this->one, $payment)->assertForbidden();
        $this->postJson(route('till.open', $this->two), ['opening_cents' => 0])->assertForbidden();
        $this->get(route('sales.index'))->assertForbidden();
        $this->assertNothingSold();
        $this->assertSame(0, PrintJob::query()->count());
    }
}
