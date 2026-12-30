<?php

namespace Tests\Feature\Reports;

use App\Http\Middleware\RequirePasswordAfterPin;
use App\Models\Product;
use App\Models\Register;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesReports;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class SellerReportTest extends TestCase
{
    use MakesReports, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $admin;

    private User $giulia;

    private User $marco;

    private Register $register;

    private Variant $shoe;

    private Sale $sale;

    /** Giulia vende tre paia; Marco ne riprende uno e ne cambia un altro. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 10:00:00');
        $this->admin = User::factory()->admin()->withPin('4821')->create(['name' => 'Zeno']);
        $this->giulia = User::factory()->create(['name' => 'Giulia']);
        $this->marco = User::factory()->create(['name' => 'Marco']);
        $this->register = Register::query()->orderBy('id')->firstOrFail();
        $this->shoe = Variant::factory()->for(Product::factory()->create(['base_price_cents' => 8000]))->create();
        $boot = Variant::factory()->for(Product::factory()->create(['base_price_cents' => 10000]))->create();
        $this->openTill($this->register, $this->admin);

        $this->actingAs($this->giulia);
        $this->fill($this->register, $this->shoe, 3);
        $this->sale = $this->sellCart($this->register);
        $this->travelTo('2027-01-13 10:00:00');
        $this->actingAs($this->marco);
        $this->giveBack($this->register, $this->sale, [$this->piece($this->sale, $this->shoe)]);
        $this->giveBack($this->register, $this->sale, [$this->piece($this->sale, $this->shoe, 1, 'difetto', 'difettoso')], [$boot->id => 1]);
    }

    public function test_a_return_is_taken_from_who_made_the_sale()
    {
        $this->assertReportMatches($this->range('2027-01-13'));

        $this->actingAs($this->admin)->get(route('reports.sellers', ['periodo' => 'mese']))->assertInertia(fn (Assert $page) => $page
            ->component('reports/sellers')
            ->count('sellers', 2)
            ->where('sellers.0.name', 'Giulia')
            ->where('sellers.0.net_cents', 8000)
            ->where('sellers.0.average_receipt_cents', 24000)
            ->where('sellers.0.pieces_per_receipt_tenths', 30)
            // La nuova vendita del cambio è di chi la registra, ma non è uno scontrino.
            ->where('sellers.1.name', 'Marco')
            ->where('sellers.1.net_cents', 10000)
            ->where('sellers.1.receipts', 0)
            ->where('sellers.1.average_receipt_cents', null)
            ->where('total.net_cents', 18000));
    }

    public function test_a_seller_with_only_returns_has_negative_takings_and_no_average()
    {
        $this->actingAs($this->admin)->get(route('reports.sellers', ['periodo' => 'oggi']))->assertInertia(fn (Assert $page) => $page
            ->where('sellers.0.name', 'Giulia')
            ->where('sellers.0.net_cents', -16000)
            ->where('sellers.0.receipts', 0)
            ->where('sellers.0.average_receipt_cents', null)
            ->where('sellers.0.pieces_per_receipt_tenths', null));
    }

    public function test_a_deactivated_seller_stays_in_the_report()
    {
        $this->giulia->update(['active' => false]);

        $this->actingAs($this->admin)->get(route('reports.sellers', ['periodo' => 'mese']))->assertInertia(fn (Assert $page) => $page
            ->where('sellers.0.name', 'Giulia')
            ->where('sellers.0.active', false)
            ->where('total.net_cents', 18000));
    }

    public function test_a_seller_sees_only_their_own_numbers()
    {
        $this->actingAs($this->giulia);
        $response = $this->get(route('reports.index', ['periodo' => 'mese']))->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('all', false)
            ->where('locked', false)
            ->where('figures.net_cents', 8000)
            ->where('figures.returns', 2)
            ->where('money', null)
            ->where('check', null));
        $response->assertDontSee('Marco')->assertDontSee('Zeno');
        // Il totale del negozio non si può ricavare da nessuna parte.
        $this->assertStringNotContainsString('18000', (string) json_encode($response->inertiaProps()));

        foreach (['reports.sellers', 'reports.margins', 'reports.returns', 'reports.anomalies', 'reports.unlock', 'low-stock.index', 'dashboard'] as $route) {
            $this->get(route($route))->assertForbidden();
            $this->get(route($route, ['formato' => 'csv']))->assertForbidden();
        }

        $csv = $this->get(route('reports.index', ['periodo' => 'mese', 'formato' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString("Totale;1;0;240,00;2;160,00;80,00\r\n", $csv);
        $this->assertStringNotContainsString('Contanti', $csv);
    }

    public function test_an_admin_with_the_pin_sees_only_their_own_until_the_password()
    {
        $this->actingAs($this->admin)->withSession([RequirePasswordAfterPin::SESSION_KEY => true]);

        $this->get(route('reports.index', ['periodo' => 'mese']))->assertInertia(fn (Assert $page) => $page
            ->where('all', false)
            ->where('locked', true)
            ->where('figures.net_cents', 0)
            ->where('check', null));
        $this->assertStringContainsString("Totale;0;0;0,00;0;0,00;0,00\r\n", $this->get(route('reports.index', ['periodo' => 'mese', 'formato' => 'csv']))->streamedContent());

        foreach (['reports.sellers', 'reports.margins', 'reports.returns', 'reports.anomalies', 'low-stock.index', 'dashboard'] as $route) {
            $this->get(route($route))->assertRedirect(route('password.confirm'));
        }

        $unlock = route('reports.unlock', ['periodo' => 'mese']);
        $this->get($unlock)->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect($unlock);
        $this->get($unlock)->assertRedirect(route('reports.index', ['periodo' => 'mese']));
        $this->get(route('reports.index', ['periodo' => 'mese']))->assertInertia(fn (Assert $page) => $page
            ->where('all', true)
            ->where('figures.net_cents', 18000));
    }

    public function test_costs_and_ratings_need_their_own_permission()
    {
        $role = Role::query()->create(['name' => 'direttore', 'permissions' => ['sales.create', 'reports.all']]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));

        $this->get(route('reports.margins'))->assertForbidden();
        $this->get(route('reports.margins', ['formato' => 'csv']))->assertForbidden();
        $this->get(route('reports.returns', ['periodo' => 'mese']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('figures.returns', 2)
            ->where('defects', null));

        foreach (['reports.index', 'reports.sellers', 'reports.returns', 'reports.anomalies', 'dashboard'] as $route) {
            $props = (string) json_encode($this->get(route($route, ['periodo' => 'mese']))->assertOk()->inertiaProps());
            $this->assertStringNotContainsString('cost_', $props);
            $this->assertStringNotContainsString('margin_', $props);
        }
    }

    public function test_returns_show_reasons_and_the_defect_rate_of_the_rating()
    {
        $this->actingAs($this->admin)->get(route('reports.returns', ['periodo' => 'oggi']))->assertInertia(fn (Assert $page) => $page
            ->where('figures.returns', 2)
            ->where('figures.returned_cents', 16000)
            ->where('outcomes', ['rimborso' => 1, 'cambio' => 1])
            ->where('reasons', [
                ['reason' => 'taglia', 'pieces' => 1, 'value_cents' => 8000],
                ['reason' => 'ripensamento', 'pieces' => 0, 'value_cents' => 0],
                ['reason' => 'difetto', 'pieces' => 1, 'value_cents' => 8000],
            ])
            ->where('defects.0.pieces', 1)
            ->where('defects.0.defects', ['percent_tenths' => 333, 'sold' => 3, 'defective' => 1, 'reliable' => false]));
    }
}
