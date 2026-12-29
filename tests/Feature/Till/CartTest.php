<?php

namespace Tests\Feature\Till;

use App\Enums\CartStatus;
use App\Enums\LocationType;
use App\Http\Controllers\Till\TillController;
use App\Models\Cart;
use App\Models\CartLine;
use App\Models\Location;
use App\Models\Product;
use App\Models\Register;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\TestCase;

class CartTest extends TestCase
{
    use ChecksStock, RefreshDatabase;

    private User $seller;

    private User $admin;

    private Register $one;

    private Register $two;

    private Variant $shoe;

    private Variant $sock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::factory()->create(['name' => 'Giulia']);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->seller);
        [$this->one, $this->two] = Register::query()->orderBy('id')->get()->all();
        $this->shoe = Variant::factory()->for(Product::factory()->create(['name' => 'Runner', 'base_price_cents' => 8990]))->create();
        $this->sock = Variant::factory()->for(Product::factory()->create(['name' => 'Calza', 'base_price_cents' => 750]))->create();
    }

    private function scan(string $code, ?Register $register = null): TestResponse
    {
        return $this->postJson(route('till.cart.scan', $register ?? $this->one), ['code' => $code]);
    }

    private function change(Variant $variant, array $data): TestResponse
    {
        return $this->putJson(route('till.cart.update', [$this->one, $variant]), $data);
    }

    private function resume(Cart $cart, Register $register): TestResponse
    {
        return $this->postJson(route('till.cart.resume', [$register, $cart]));
    }

    /** @return array<int, int> pezzi per id della variante */
    private function lines(Cart $cart): array
    {
        return $cart->lines()->orderBy('variant_id')->pluck('qty', 'variant_id')->all();
    }

    public function test_every_scan_adds_a_piece_and_the_server_makes_the_totals()
    {
        $this->scan($this->shoe->qr_code)->assertOk()->assertJsonPath('added.qty', 1);
        $this->scan(strtolower($this->shoe->qr_code))->assertJsonPath('added.qty', 2)->assertJsonPath('added.name', 'Runner');

        $this->scan('v'.$this->sock->id)
            ->assertJsonCount(2, 'state.cart.lines')
            ->assertJsonPath('state.cart.lines.0.name', 'Calza')
            ->assertJsonPath('state.cart.lines.1.price_cents', 8990)
            ->assertJsonPath('state.cart.lines.1.total_cents', 17980)
            ->assertJsonPath('state.cart.pieces', 3)
            ->assertJsonPath('state.cart.total_cents', 18730);
        $this->assertSame(1, Cart::query()->count());
    }

    public function test_a_wrong_code_explains_itself_and_leaves_the_cart_alone()
    {
        $this->scan($this->shoe->qr_code);
        $this->sock->update(['active' => false]);
        $retired = Variant::factory()->for(Product::factory()->inactive()->create())->create();

        $this->scan('V00099999')->assertUnprocessable()->assertJsonPath('message', 'Nessun articolo con il codice V00099999.');
        $this->assertStringContainsString('disattivato', $this->scan($this->sock->qr_code)->assertUnprocessable()->json('message'));
        $this->scan($retired->qr_code)->assertUnprocessable();
        $message = $this->scan('S00000451')->assertUnprocessable()->json('message');
        $this->assertStringContainsString('codice di una vendita', $message);
        $this->assertStringContainsString('tappa 12', $message);
        $this->postJson(route('till.cart.scan', $this->one), ['code' => ''])->assertUnprocessable();

        $this->assertSame([$this->shoe->id => 1], $this->lines(Cart::query()->sole()));
    }

    public function test_a_short_code_that_is_also_a_name_is_searched()
    {
        Variant::factory()->for(Product::factory()->create(['name' => 'Stivale V1']))->create();

        $this->scan('V1')->assertOk()->assertExactJson(['search' => 'V1']);
        $this->assertDatabaseCount('carts', 0);
        // Il codice intero, come lo scrive il lettore, vale sempre come codice.
        $this->scan($this->shoe->qr_code)->assertJsonPath('added.name', 'Runner');
    }

    public function test_quantities_change_and_lines_go_away()
    {
        $this->scan($this->shoe->qr_code);
        $this->scan($this->sock->qr_code);

        $this->change($this->shoe, ['change' => 1])->assertOk();
        $this->change($this->shoe, ['change' => 1])->assertJsonPath('state.cart.pieces', 4);
        $this->change($this->shoe, ['change' => -1])->assertJsonPath('state.cart.pieces', 3);
        $this->change($this->sock, ['change' => -1])->assertJsonPath('state.cart.pieces', 3);
        $this->change($this->sock, ['qty' => '12'])->assertJsonPath('state.cart.pieces', 14);
        foreach (['0', '-1', '1,5', 'x', '1000', ''] as $wrong) {
            $this->change($this->sock, ['qty' => $wrong])->assertUnprocessable();
        }
        $this->change($this->sock, ['change' => 5])->assertUnprocessable();
        $this->change($this->sock, ['qty' => 999])->assertOk();
        $this->scan($this->sock->qr_code)->assertUnprocessable();

        $this->deleteJson(route('till.cart.remove', [$this->one, $this->sock]))->assertJsonCount(1, 'state.cart.lines');
        $this->change($this->sock, ['qty' => 1])->assertUnprocessable();
        // Con l'ultima riga se ne va il carrello.
        $this->deleteJson(route('till.cart.remove', [$this->one, $this->shoe]))->assertJsonPath('state.cart', null);
        $this->deleteJson(route('till.cart.remove', [$this->one, $this->shoe]))->assertOk();
        $this->assertDatabaseCount('carts', 0);
    }

    public function test_the_cart_is_cleared()
    {
        $this->scan($this->shoe->qr_code);
        $this->scan($this->sock->qr_code, $this->two);

        $this->deleteJson(route('till.cart.clear', $this->one))->assertJsonPath('state.cart', null);
        $this->deleteJson(route('till.cart.clear', $this->one))->assertOk();

        $this->assertSame([$this->sock->id => 1], $this->lines(Cart::query()->sole()));
    }

    public function test_a_suspended_cart_comes_back_the_same_on_another_register()
    {
        $this->scan($this->shoe->qr_code);
        $this->scan($this->shoe->qr_code);
        $this->scan($this->sock->qr_code);
        $before = $this->getJson(route('till.cart.show', $this->one))->json('state.cart');

        $this->postJson(route('till.cart.suspend', $this->one))
            ->assertJsonPath('state.cart', null)
            ->assertJsonPath('state.suspended.0.user', 'Giulia')
            ->assertJsonPath('state.suspended.0.pieces', 3)
            ->assertJsonPath('state.suspended.0.total_cents', 18730);
        $this->getJson(route('till.cart.show', $this->two))->assertJsonCount(1, 'state.suspended');

        $this->resume(Cart::query()->sole(), $this->two)
            ->assertJsonPath('state.cart', $before)
            ->assertJsonPath('state.suspended', []);
        $this->getJson(route('till.cart.show', $this->one))->assertJsonPath('state.cart', null);
    }

    public function test_an_empty_cart_is_not_suspended()
    {
        $this->postJson(route('till.cart.suspend', $this->one))->assertUnprocessable();
        $this->assertDatabaseCount('carts', 0);
    }

    public function test_a_cart_is_resumed_only_once()
    {
        $this->scan($this->shoe->qr_code);
        $this->postJson(route('till.cart.suspend', $this->one));
        $cart = Cart::query()->sole();
        $this->scan($this->sock->qr_code, $this->two);

        $this->resume($cart, $this->one)->assertOk();
        $message = $this->resume($cart, $this->two)->assertUnprocessable()->json('message');

        $this->assertStringContainsString('ripreso', $message);
        $this->assertSame($this->one->id, $cart->refresh()->register_id);
        // Il tentativo fallito non sospende il carrello di chi ci ha provato.
        $this->getJson(route('till.cart.show', $this->two))->assertJsonPath('state.cart.pieces', 1)->assertJsonPath('state.suspended', []);
    }

    public function test_resuming_suspends_the_cart_that_was_open()
    {
        $this->scan($this->shoe->qr_code);
        $this->postJson(route('till.cart.suspend', $this->one));
        $first = Cart::query()->sole();
        $this->scan($this->sock->qr_code);

        $this->resume($first, $this->one)
            ->assertJsonPath('state.cart.lines.0.name', 'Runner')
            ->assertJsonCount(1, 'state.suspended')
            ->assertJsonPath('state.suspended.0.total_cents', 750);
        $this->assertSame(1, Cart::query()->where('status', CartStatus::Active)->count());
    }

    public function test_a_price_changed_during_the_suspension_is_the_new_one_and_is_reported()
    {
        $pricing = app(PricingService::class);
        $pricing->setVariantPrice($this->sock, 700, $this->admin);
        $this->scan($this->shoe->qr_code);
        $this->scan($this->sock->qr_code);
        $this->travel(5)->minutes();
        $this->postJson(route('till.cart.suspend', $this->one));
        $this->travel(5)->minutes();
        $pricing->setBasePrice($this->shoe->product, 7990, $this->admin);
        $pricing->setVariantPrice($this->sock, null, $this->admin);

        $this->getJson(route('till.cart.show', $this->one))->assertJsonPath('state.suspended.0.total_cents', 7990 + 750);
        $this->resume(Cart::query()->sole(), $this->one)
            ->assertJsonPath('state.cart.lines.0.old_price_cents', 700)
            ->assertJsonPath('state.cart.lines.0.price_cents', 750)
            ->assertJsonPath('state.cart.lines.1.old_price_cents', 8990)
            ->assertJsonPath('state.cart.lines.1.price_cents', 7990)
            ->assertJsonPath('state.cart.total_cents', 7990 + 750);

        // Una riga nata dopo la ripresa non ha un prezzo di prima da confrontare.
        $this->travel(5)->minutes();
        $this->deleteJson(route('till.cart.remove', [$this->one, $this->shoe]));
        $this->scan($this->shoe->qr_code)->assertJsonPath('state.cart.lines.0.old_price_cents', null);
    }

    public function test_a_price_changed_in_the_same_second_of_the_suspension_is_reported()
    {
        $this->scan($this->shoe->qr_code);
        $this->travel(5)->minutes();
        $this->freezeSecond();
        $this->postJson(route('till.cart.suspend', $this->one));
        app(PricingService::class)->setBasePrice($this->shoe->product, 7990, $this->admin);

        $this->resume(Cart::query()->sole(), $this->one)->assertJsonPath('state.cart.lines.0.old_price_cents', 8990);
    }

    public function test_an_unchanged_price_is_not_reported()
    {
        $this->scan($this->shoe->qr_code);
        $this->travel(5)->minutes();
        $this->postJson(route('till.cart.suspend', $this->one));
        $this->travel(5)->minutes();

        $this->resume(Cart::query()->sole(), $this->one)->assertJsonPath('state.cart.lines.0.old_price_cents', null);
    }

    public function test_prices_cannot_be_sent_by_the_seller()
    {
        $this->postJson(route('till.cart.add', [$this->one, $this->shoe]), ['price_cents' => 1])->assertJsonPath('state.cart.total_cents', 8990);
        $this->change($this->shoe, ['qty' => 2, 'price_cents' => 1])->assertJsonPath('state.cart.total_cents', 17980);
    }

    public function test_the_cart_reports_the_shop_stock_without_moving_it()
    {
        $shop = Location::ofType(LocationType::Shop);
        $this->addStock($this->shoe, $shop, 1);
        $this->addStock($this->shoe, Location::ofType(LocationType::Warehouse), 5);
        $movements = StockMovement::query()->count();

        $this->scan($this->shoe->qr_code);
        $this->scan($this->shoe->qr_code)->assertOk()
            ->assertJsonPath('state.cart.lines.0.qty', 2)
            ->assertJsonPath('state.cart.lines.0.in_shop', 1);
        $this->scan($this->sock->qr_code)->assertJsonPath('state.cart.lines.0.in_shop', 0);
        $this->postJson(route('till.cart.suspend', $this->one));

        $this->assertSame(1, $this->stock($this->shoe, $shop));
        $this->assertSame($movements, StockMovement::query()->count());
        $this->assertStockMatchesMovements();
    }

    public function test_an_article_disabled_while_in_the_cart_stays_but_does_not_grow()
    {
        $this->scan($this->shoe->qr_code);
        $this->scan($this->shoe->qr_code);
        $this->shoe->product->update(['active' => false]);

        $this->change($this->shoe, ['change' => 1])->assertUnprocessable();
        $this->change($this->shoe, ['change' => -1])->assertOk()->assertJsonPath('state.cart.lines.0.active', false);
    }

    public function test_the_device_remembers_its_register_when_the_seller_changes()
    {
        $marco = User::factory()->pinOnly('4821')->create();

        $this->get(route('till.show'))->assertInertia(fn (Assert $page) => $page
            ->component('till/show')->where('register', null)->has('registers', 2));
        $this->post(route('till.choose'), ['register_id' => $this->two->id])
            ->assertRedirect(route('till.show'))
            ->assertCookie(TillController::COOKIE, (string) $this->two->id);
        $this->scan($this->shoe->qr_code, $this->two);

        $this->withCookie(TillController::COOKIE, (string) $this->two->id);
        $this->post(route('pin.change'))->assertCookieNotExpired(TillController::COOKIE);
        $this->assertGuest();
        $this->post(route('pin.store'), ['user_id' => $marco->id, 'pin' => '4821']);

        $this->get(route('till.show'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $marco->id)
            ->where('register.name', 'Cassa 2')
            ->where('state.cart.pieces', 1));
        // Chi sospende è chi risulta nell'elenco.
        $this->postJson(route('till.cart.suspend', $this->two))->assertJsonPath('state.suspended.0.user', $marco->name);
    }

    public function test_the_search_lists_only_articles_on_sale()
    {
        $gone = Product::factory()->inactive()->create(['name' => 'Runner vecchia']);
        $this->addStock(Variant::factory()->for($gone)->create(), Location::ofType(LocationType::Shop), 1);

        $this->getJson(route('till.products', ['cerca' => 'runner']))
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.id', $this->shoe->product_id);
    }

    public function test_costs_and_suppliers_never_reach_the_till()
    {
        $this->shoe->forceFill(['avg_cost' => '43.2100'])->save();
        $this->scan($this->shoe->qr_code);
        $this->withCookie(TillController::COOKIE, (string) $this->one->id);

        foreach ([
            $this->get(route('till.show')),
            $this->getJson(route('till.cart.show', $this->one)),
            $this->getJson(route('till.products')),
        ] as $response) {
            $response->assertOk();
            foreach (['43.21', '_cost', 'cost_', 'costs', 'supplier'] as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent());
            }
        }
    }

    public function test_the_till_needs_the_permission_to_sell()
    {
        $role = Role::named(Role::SELLER);
        $role->update(['permissions' => ['stock.view']]);
        $this->actingAs($this->seller->fresh());

        $this->get(route('till.show'))->assertForbidden();
        $this->getJson(route('till.products'))->assertForbidden();
        $this->scan($this->shoe->qr_code)->assertForbidden();
        $this->get(route('home'))->assertRedirect(route('articles.index'));
        $this->assertSame(0, CartLine::query()->count());
    }
}
