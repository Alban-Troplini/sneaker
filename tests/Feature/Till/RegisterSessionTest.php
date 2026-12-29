<?php

namespace Tests\Feature\Till;

use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class RegisterSessionTest extends TestCase
{
    use RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $seller;

    private User $admin;

    private Register $one;

    private Variant $shoe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::factory()->create(['name' => 'Giulia']);
        $this->admin = User::factory()->admin()->create(['name' => 'Alban']);
        $this->actingAs($this->seller);
        $this->one = Register::query()->orderBy('id')->firstOrFail();
        $this->shoe = Variant::factory()->for(Product::factory()->create(['base_price_cents' => 8990]))->create();
    }

    private function open(mixed $cents): TestResponse
    {
        return $this->postJson(route('till.open', $this->one), ['opening_cents' => $cents]);
    }

    private function close(RegisterSession $session, int $counted, int $expected): TestResponse
    {
        return $this->postJson(route('till.close', $session), ['counted_cents' => $counted, 'expected_cents' => $expected]);
    }

    public function test_a_register_opens_once_with_its_fund()
    {
        $this->getJson(route('till.cart.show', $this->one))->assertJsonPath('state.session', null);
        foreach ([null, -1, '10,50', 10_000_000] as $wrong) {
            $this->open($wrong)->assertUnprocessable();
        }

        $this->open(10000)->assertOk()
            ->assertJsonPath('state.session.user', 'Giulia')
            ->assertJsonPath('state.session.opening_cents', 10000)
            ->assertJsonPath('state.session.expected_cents', 10000)
            ->assertJsonPath('state.session.old', false);

        $message = $this->open(5000)->assertUnprocessable()->json('message');
        $this->assertStringContainsString('già aperta', $message);
        $this->assertStringContainsString('100,00 €', $message);
        $this->assertSame(10000, RegisterSession::query()->sole()->opening_cents);
    }

    public function test_the_closing_compares_counted_and_expected_cash()
    {
        $session = $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $this->sellCart($this->one, ['cash_received_cents' => 10000]);
        $this->fill($this->one, $this->shoe);
        $this->sellCart($this->one, ['card_cents' => 8990]);

        $this->actingAs($this->admin);
        $this->close($session, 18730, 18990)->assertOk()
            ->assertJsonPath('state.session', null)
            ->assertJsonPath('closing.expected_cents', 18990)
            ->assertJsonPath('closing.counted_cents', 18730)
            ->assertJsonPath('closing.user', 'Alban');

        $this->assertDatabaseHas('register_sessions', ['id' => $session->id, 'closed_by' => $this->admin->id, 'counted_cents' => 18730, 'expected_cents' => 18990]);
        // Dopo la chiusura la cassa si riapre da capo.
        $this->open(0)->assertOk()->assertJsonPath('state.session.expected_cents', 0);
    }

    public function test_a_closing_does_not_change()
    {
        $session = $this->openTill($this->one, $this->seller);
        $this->close($session, 9000, 10000)->assertOk();

        // La stessa richiesta ripetuta dà la stessa risposta, una diversa viene rifiutata.
        $this->close($session, 9000, 10000)->assertOk()->assertJsonPath('closing.counted_cents', 9000);
        $this->close($session, 10000, 10000)->assertUnprocessable();
        $this->assertSame(9000, $session->refresh()->counted_cents);

        foreach ([fn () => $session->forceFill(['counted_cents' => 10000])->save(), fn () => $session->delete()] as $change) {
            try {
                $change();
                $this->fail('Doveva rifiutare.');
            } catch (LogicException) {
            }
        }
    }

    public function test_a_sale_arrived_while_counting_asks_to_count_again()
    {
        $session = $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);
        $this->sellCart($this->one);

        $this->close($session, 10000, 10000)->assertUnprocessable()->assertJsonPath('changed', true);
        $this->assertNull($session->refresh()->closed_at);
        $this->close($session, 18990, 18990)->assertOk();
    }

    public function test_the_cart_survives_the_closing()
    {
        $session = $this->openTill($this->one, $this->seller);
        $this->fill($this->one, $this->shoe);

        $this->close($session, 10000, 10000)->assertJsonPath('state.cart.pieces', 1);
    }

    public function test_a_register_left_open_the_day_before_is_reported()
    {
        $this->openTill($this->one, $this->seller);
        $this->travel(1)->day();

        $this->getJson(route('till.cart.show', $this->one))->assertJsonPath('state.session.old', true);
    }

    public function test_an_open_register_is_not_disabled()
    {
        $session = $this->openTill($this->one, $this->seller);
        $this->actingAs($this->admin);
        $data = ['name' => 'Cassa 1', 'receipt_printer_id' => null, 'invoice_printer_id' => null, 'active' => false];

        $this->put(route('registers.update', $this->one), $data)->assertSessionHasErrors('active');
        $this->assertTrue($this->one->refresh()->active);

        $this->close($session, 10000, 10000);
        $this->put(route('registers.update', $this->one), $data)->assertSessionHasNoErrors();
        $this->open(0)->assertConflict();
    }

    public function test_only_the_admin_reads_the_closings()
    {
        $this->close($this->openTill($this->one, $this->seller), 9000, 10000);
        $this->openTill($this->one, $this->seller);

        $this->get(route('closings.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('closings.index'))->assertInertia(fn (Assert $page) => $page
            ->component('closings/index')
            ->has('closings', 1)
            ->where('closings.0.register', 'Cassa 1')
            ->where('closings.0.opened_by', 'Giulia')
            ->where('closings.0.closed_by', 'Giulia')
            ->where('closings.0.opening_cents', 10000)
            ->where('closings.0.expected_cents', 10000)
            ->where('closings.0.counted_cents', 9000));
    }
}
