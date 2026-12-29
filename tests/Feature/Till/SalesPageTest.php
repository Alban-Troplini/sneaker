<?php

namespace Tests\Feature\Till;

use App\Http\Controllers\Till\TillController;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class SalesPageTest extends TestCase
{
    use RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $giulia;

    private User $marco;

    private User $admin;

    private Register $one;

    private Register $two;

    private Sale $first;

    private Sale $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->giulia = User::factory()->create(['name' => 'Giulia']);
        $this->marco = User::factory()->create(['name' => 'Marco']);
        $this->admin = User::factory()->admin()->withPin('4821')->create();
        [$this->one, $this->two] = Register::query()->orderBy('id')->get()->all();
        $shoe = Variant::factory()->for(Product::factory()->create(['name' => 'Runner', 'base_price_cents' => 8990]))->create();
        $this->openTill($this->one, $this->admin);

        $this->actingAs($this->giulia);
        $this->fill($this->one, $shoe, 2);
        $this->first = $this->sellCart($this->one, ['cash_received_cents' => 20000]);
        $this->actingAs($this->marco);
        $this->fill($this->one, $shoe);
        $this->second = $this->sellCart($this->one, ['card_cents' => 8990]);
        app(PricingService::class)->setBasePrice($shoe->product, 5000, $this->admin);
    }

    public function test_everyone_sees_their_own_sales()
    {
        $this->actingAs($this->giulia);

        $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page
            ->component('sales/index')
            ->has('sales', 1)
            ->where('sales.0.code', $this->first->code)
            ->where('sales.0.pieces', 2)
            ->where('sales.0.total_cents', 17980)
            ->where('all', false)->where('locked', false));
        $this->get(route('sales.show', $this->first))->assertInertia(fn (Assert $page) => $page
            ->component('sales/show')
            ->where('sale.register', 'Cassa 1')
            ->where('sale.lines.0.unit_price_cents', 8990)
            ->where('sale.cash_received_cents', 20000)
            ->where('sale.change_cents', 2020)
            ->where('sale.receipt.status', 'in_attesa'));

        $this->get(route('sales.show', $this->second))->assertForbidden();
        $this->post(route('sales.reprint', $this->second))->assertForbidden();
        $this->postJson(route('till.reprint', [$this->one, $this->second]))->assertForbidden();
        $this->get(route('sales.unlock'))->assertForbidden();
    }

    public function test_the_admin_sees_everyone()
    {
        $this->actingAs($this->admin);

        $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page
            ->has('sales', 2)->where('sales.0.user', 'Marco')->where('sales.1.user', 'Giulia')->where('all', true));
        $this->get(route('sales.show', $this->second))->assertOk();
    }

    public function test_the_admin_with_the_pin_confirms_the_password_first()
    {
        $this->post(route('logout'));
        $this->post(route('pin.store'), ['user_id' => $this->admin->id, 'pin' => '4821']);

        $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page->has('sales', 0)->where('all', false)->where('locked', true));
        $this->get(route('sales.show', $this->first))->assertRedirect(route('password.confirm'));
        $this->post(route('sales.reprint', $this->first))->assertForbidden();
        $this->get(route('sales.unlock'))->assertRedirect(route('password.confirm'));

        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect(route('sales.unlock'));
        $this->get(route('sales.unlock'))->assertRedirect(route('sales.index'));
        $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page->has('sales', 2)->where('all', true)->where('locked', false));
    }

    public function test_the_reprint_goes_to_the_register_of_this_device()
    {
        $desk = Printer::query()->forceCreate(['name' => 'Ricevute banco', 'type' => 'ricevute', 'paper_width_mm' => 80]);
        $this->two->update(['receipt_printer_id' => $desk->id]);
        $this->moveTo('stampati', PrintJob::query()->where('document_id', $this->first->id)->sole());
        $this->actingAs($this->giulia)->withCookie(TillController::COOKIE, (string) $this->two->id);

        $this->post(route('sales.reprint', $this->first))->assertRedirect(route('sales.show', $this->first));

        $jobs = PrintJob::query()->where('document_id', $this->first->id)->orderBy('id')->get();
        $this->assertCount(2, $jobs);
        $this->assertSame($desk->id, $jobs->last()->printer_id);
        $this->assertContains($jobs->last()->file_name, $this->waitingFiles());
    }
}
