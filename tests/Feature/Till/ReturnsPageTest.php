<?php

namespace Tests\Feature\Till;

use App\Enums\LocationType;
use App\Http\Controllers\Till\TillController;
use App\Models\Location;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\IssuesInvoices;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class ReturnsPageTest extends TestCase
{
    use ChecksStock, IssuesInvoices, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $giulia;

    private User $marco;

    private User $admin;

    private Register $one;

    private Variant $shoe;

    private Variant $boot;

    private RegisterSession $session;

    private Sale $sale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 10:00:00');
        $this->giulia = User::factory()->create(['name' => 'Giulia Rossi']);
        $this->marco = User::factory()->create(['name' => 'Marco']);
        $this->admin = User::factory()->admin()->withPin('4821')->create();
        $this->one = Register::query()->orderBy('id')->firstOrFail();
        $this->shoe = Variant::factory()->for(Product::factory()->create(['name' => 'Runner', 'base_price_cents' => 8990]))->create();
        $this->boot = Variant::factory()->for(Product::factory()->create(['name' => 'Stivale', 'base_price_cents' => 12900]))->create();
        $this->shoe->forceFill(['avg_cost' => '43.2100'])->save();
        $this->boot->forceFill(['avg_cost' => '43.2100'])->save();
        $this->addStock($this->shoe, Location::ofType(LocationType::Shop), 10);
        $this->addStock($this->boot, Location::ofType(LocationType::Shop), 10);
        $this->session = $this->openTill($this->one, $this->giulia);
        $this->fillCompany();
        $this->actingAs($this->giulia)->withCookie(TillController::COOKIE, (string) $this->one->id);
        $this->fill($this->one, $this->shoe, 3);
        $this->sale = Sale::query()->findOrFail($this->sellWithInvoice($this->one)->assertOk()->json('sale.id'));
    }

    private function assertNoSecrets(TestResponse $response): void
    {
        $sent = (string) $response->getContent();

        foreach (['43.21', 'avg_cost', 'unit_cost', 'margin', 'supplier'] as $word) {
            $this->assertStringNotContainsString($word, $sent);
        }
    }

    public function test_the_sale_code_opens_the_return_and_leaves_the_cart()
    {
        $this->actingAs($this->marco);
        $this->fill($this->one, $this->boot);

        $url = $this->postJson(route('till.cart.scan', $this->one), ['code' => $this->sale->code])->assertOk()->json('return_url');

        $this->assertSame(route('returns.create', ['vendita' => $this->sale->code]), $url);
        $this->assertDatabaseCount('carts', 1);
        $this->get($url)->assertOk();
    }

    public function test_the_sale_of_another_seller_shows_only_what_is_needed()
    {
        $this->giveBack($this->one, $this->sale, [$this->piece($this->sale, $this->shoe)]);
        $this->actingAs($this->marco);

        foreach ([$this->sale->code, (string) $this->sale->id, "s{$this->sale->id}"] as $text) {
            $page = $this->get(route('returns.create', ['vendita' => $text]))->assertInertia(fn (Assert $page) => $page
                ->component('returns/create')
                ->where('problem', null)
                ->where('register.name', 'Cassa 1')
                ->where('drawer_cents', 10000 + 26970 - 8990)
                ->where('sale.code', $this->sale->code)
                ->where('sale.lines.0.qty', 3)->where('sale.lines.0.returned', 1)->where('sale.lines.0.remaining', 2)
                ->where('sale.refundable', ['contanti' => 17980, 'carta' => 0])
                ->where('sale.terms.last_day', '2027-01-27')->where('sale.terms.open', true)
                ->where('sale.terms.warranty_day', '2029-01-12')
                ->where('sale.invoice', ['label' => '1/2027', 'has_email' => true]));
            $this->assertNoSecrets($page);
            // Niente venditore e niente cliente.
            $this->assertStringNotContainsString('Giulia', (string) $page->getContent());
            $this->assertStringNotContainsString('Studio Esempio', (string) $page->getContent());
            $this->assertStringNotContainsString('cliente@esempio.it', (string) $page->getContent());
        }

        // Renderla sì, aprirla no.
        $this->get(route('sales.show', $this->sale))->assertForbidden();
    }

    public function test_a_wrong_sale_is_explained()
    {
        foreach (['S00009999' => 'Nessuna vendita', '9999' => 'Nessuna vendita', $this->shoe->qr_code => 'codice di un articolo', 'pippo' => 'non è un numero di vendita'] as $text => $message) {
            $this->get(route('returns.create', ['vendita' => (string) $text]))->assertInertia(fn (Assert $page) => $page
                ->where('sale', null)
                ->where('problem', fn (string $problem) => str_contains($problem, $message)));
        }
        $this->postJson(route('returns.store', $this->one), ['sale_id' => 9999])->assertUnprocessable();
    }

    public function test_new_articles_are_found_like_at_the_till()
    {
        $find = fn (string $code) => $this->getJson(route('returns.item', ['codice' => $code]));

        $response = $find($this->boot->qr_code)->assertOk()->assertJsonPath('item.price_cents', 12900)->assertJsonPath('item.in_shop', 10);
        $this->assertNoSecrets($response);
        $find('stivale')->assertExactJson(['search' => 'stivale']);
        $find('V00099999')->assertUnprocessable();
        $find($this->sale->code)->assertUnprocessable();
        $this->boot->product->forceFill(['active' => false])->save();
        $find($this->boot->qr_code)->assertUnprocessable();
    }

    public function test_everyone_sees_the_returns_they_made()
    {
        $this->actingAs($this->marco);
        $return = $this->giveBack($this->one, $this->sale, [$this->piece($this->sale, $this->shoe)], [$this->boot->id => 1]);

        $list = $this->get(route('returns.index'))->assertInertia(fn (Assert $page) => $page
            ->component('returns/index')->has('returns', 1)
            ->where('returns.0.code', $return->code)->where('returns.0.difference_cents', 3910)
            ->where('returns.0.credit_note', '1/2027')->where('all', false));
        $detail = $this->get(route('returns.show', $return))->assertInertia(fn (Assert $page) => $page
            ->component('returns/show')
            ->where('record.total_cents', 8990)->where('record.exchange.total_cents', 12900)
            ->where('record.exchange.paid', [['method' => 'contanti', 'amount_cents' => 3910]])
            ->where('record.receipt.status', 'in_attesa')->where('record.note.label', '1/2027')
            ->where('can_open_sale', false)->where('can_open_exchange', true)->where('can_open_note', false)
            ->where('can_invoice_exchange', true));
        $this->assertNoSecrets($list);
        $this->assertNoSecrets($detail);

        // Chi ha fatto la vendita vede che c'è un reso, ma non lo apre.
        $this->actingAs($this->giulia);
        $this->get(route('returns.index'))->assertInertia(fn (Assert $page) => $page->has('returns', 0));
        $this->get(route('returns.show', $return))->assertForbidden();
        $this->post(route('returns.reprint', $return))->assertForbidden();
        $this->post(route('invoices.print', $return->creditNote))->assertForbidden();
        $sale = $this->get(route('sales.show', $this->sale))->assertInertia(fn (Assert $page) => $page
            ->where('sale.returns.0.code', $return->code)->where('sale.returns.0.can_open', false)
            ->where('sale.lines.0.returned', 1)->where('sale.remaining_pieces', 2)->where('can_invoice', false));
        $this->assertNoSecrets($sale);
        $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page->where('sales.0.returned', 1)->where('sales.0.pieces', 3));

        $this->actingAs($this->admin);
        $this->get(route('returns.index'))->assertInertia(fn (Assert $page) => $page->has('returns', 1)->where('all', true));
        $this->get(route('returns.show', $return))->assertOk();
        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page
            ->where('jobs', fn ($jobs) => collect($jobs)->contains(fn ($job) => $job['document'] === 'reso' && $job['return_code'] === $return->code)));
    }

    public function test_the_admin_with_the_pin_confirms_the_password_first()
    {
        $return = $this->giveBack($this->one, $this->sale, [$this->piece($this->sale, $this->shoe)]);
        $this->post(route('logout'));
        $this->post(route('pin.store'), ['user_id' => $this->admin->id, 'pin' => '4821']);

        $this->get(route('returns.index'))->assertInertia(fn (Assert $page) => $page->has('returns', 0)->where('locked', true));
        $this->get(route('returns.show', $return))->assertRedirect(route('password.confirm'));
        $this->get(route('returns.unlock'))->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect(route('returns.unlock'));
        $this->get(route('returns.unlock'))->assertRedirect(route('returns.index'));
        $this->get(route('returns.index'))->assertInertia(fn (Assert $page) => $page->has('returns', 1));
    }

    public function test_the_closing_shows_sales_and_refunds_apart()
    {
        // 269,70 in contanti; poi 129 con carta, un rimborso e un cambio con 39,10 in contanti.
        $this->fill($this->one, $this->boot);
        $this->sellCart($this->one, ['card_cents' => 12900]);
        $this->giveBack($this->one, $this->sale, [$this->piece($this->sale, $this->shoe)]);
        $this->giveBack($this->one, $this->sale, [$this->piece($this->sale, $this->shoe)], [$this->boot->id => 1]);
        $expected = 10000 + 26970 - 8990 + 3910;

        $this->getJson(route('till.cart.show', $this->one))
            ->assertJsonPath('state.session.expected_cents', $expected)->assertJsonPath('state.session.refunds_cents', 8990);
        // Chi contava senza il rimborso deve ricontare.
        $close = fn (int $shown) => $this->postJson(route('till.close', $this->session), ['counted_cents' => $expected, 'expected_cents' => $shown]);
        $this->assertStringContainsString('una vendita o un reso', $close(10000 + 26970)->assertUnprocessable()->assertJsonPath('changed', true)->json('message'));
        $close($expected)->assertOk()->assertJsonPath('closing.refunds_cents', 8990);

        $this->actingAs($this->admin)->get(route('closings.index'))->assertInertia(fn (Assert $page) => $page
            ->where('closings.0.sales', ['contanti' => 26970 + 3910, 'carta' => 12900])
            ->where('closings.0.refunds', ['contanti' => 8990, 'carta' => 0])
            ->where('closings.0.exchanged_cents', 8990)
            ->where('closings.0.expected_cents', $expected));
    }

    public function test_the_days_are_a_setting_up_to_thirty()
    {
        $this->put(route('shop-settings.returns'), ['return_days' => 20])->assertForbidden();
        $this->actingAs($this->admin);
        $this->get(route('shop-settings.edit'))->assertInertia(fn (Assert $page) => $page->where('settings.return_days', 15)->where('max_return_days', 30));

        foreach (['31', '0', '', 'dieci', '1.5'] as $days) {
            $this->put(route('shop-settings.returns'), ['return_days' => $days])->assertSessionHasErrors('return_days');
        }
        $this->put(route('shop-settings.returns'), ['return_days' => 30])->assertSessionHasNoErrors();
        $this->get(route('returns.create', ['vendita' => $this->sale->code]))->assertInertia(fn (Assert $page) => $page
            ->where('sale.terms.days', 30)->where('sale.terms.last_day', '2027-02-11'));
    }
}
