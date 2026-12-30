<?php

namespace Tests\Feature;

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use App\Support\ShopTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

/**
 * Un venditore in albanese e uno in italiano, ognuno sulla sua cassa: i messaggi
 * del server arrivano a ciascuno nella sua lingua, e i numeri sono gli stessi.
 */
class SellerLanguageTest extends TestCase
{
    use ChecksStock, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $arta;

    private User $marco;

    private Register $one;

    private Register $two;

    private Variant $shoe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-13 10:30:00');
        $this->arta = User::factory()->create(['name' => 'Arta', 'language' => 'sq']);
        $this->marco = User::factory()->create(['name' => 'Marco']);
        [$this->one, $this->two] = Register::query()->orderBy('id')->get()->all();
        $this->shoe = Variant::factory()->for(Product::factory()->create(['name' => 'Runner', 'base_price_cents' => 8990]))->create();
        $this->addStock($this->shoe, Location::ofType(LocationType::Shop), 10);
    }

    public function test_the_till_answers_each_seller_in_their_language()
    {
        foreach ([
            [$this->arta, $this->one, 'është e mbyllur: për të arkëtuar duhet hapur. Shporta mbeti siç ishte.', 'Shkruaj fondin fillestar në euro, nga 0 deri në 99.999,99.', 'Asnjë artikull me kodin V00099999.', 'Totali ka ndryshuar: tani është 89,90 €. Kontrollo dhe konfirmo.'],
            [$this->marco, $this->two, 'è chiusa: per incassare va aperta. Il carrello è rimasto com\'era.', 'Scrivi il fondo iniziale in euro, da 0 a 99.999,99.', 'Nessun articolo con il codice V00099999.', 'Il totale è cambiato: ora è 89,90 €. Controlla e conferma.'],
        ] as [$seller, $register, $closed, $opening, $missing, $changed]) {
            $this->actingAs($seller);
            $this->postJson(route('till.cart.scan', $register), ['code' => 'V00099999'])->assertUnprocessable()->assertJsonPath('message', $missing);
            $this->fill($register, $this->shoe);
            $payment = $this->payment($register);

            $this->sell($register, $payment)->assertUnprocessable()->assertJsonPath('message', "{$register->name} {$closed}");
            $this->postJson(route('till.open', $register), ['opening_cents' => null])->assertUnprocessable()->assertJsonPath('errors.opening_cents.0', $opening);
            $this->postJson(route('till.open', $register), ['opening_cents' => 5000])->assertOk();

            $answer = $this->sell($register, [...$payment, 'total_cents' => 1, 'cash_cents' => 1])->assertUnprocessable()->assertJsonPath('changed', true);
            $this->assertSame($changed, str_replace("\u{A0}", ' ', $answer->json('message')));
            $this->sell($register, $payment)->assertOk()->assertJsonPath('sale.total_cents', 8990);
        }

        $this->assertSame([8990, 8990], Sale::query()->orderBy('id')->pluck('total_cents')->all());
    }

    public function test_returns_and_transfers_answer_in_albanian()
    {
        $this->openTill($this->one, $this->arta);
        $this->actingAs($this->arta);
        $this->fill($this->one, $this->shoe);
        $sale = $this->sellCart($this->one);

        $this->get(route('returns.create', ['vendita' => 'S00000999']))
            ->assertInertia(fn (Assert $page) => $page->where('problem', 'Asnjë shitje me kodin S00000999. Kontrollo numrin në kupon.'));

        $draft = $this->draft($sale, [$this->piece($sale, $this->shoe)]);
        $this->send($this->one, $draft)->assertOk();
        $this->send($this->one, [...$draft, 'client_uuid' => fake()->uuid()])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Një artikull është kthyer tashmë i gjithi. Kontrollo përsëri copët.');

        [$shop, $warehouse] = [Location::ofType(LocationType::Shop), Location::ofType(LocationType::Warehouse)];
        $transfer = fn (int $from, int $to, int $qty) => $this->post(route('transfers.store'), [
            'from_location_id' => $from,
            'to_location_id' => $to,
            'quantities' => [['variant_id' => $this->shoe->id, 'qty' => $qty]],
        ]);

        $transfer($shop->id, $shop->id, 1)->assertSessionHasErrors(['to_location_id' => 'Vendi i mbërritjes duhet të jetë i ndryshëm nga ai i nisjes.']);
        $transfer($shop->id, $warehouse->id, 0)->assertSessionHasErrors(['quantities' => 'Shkruaj sa copë do të transferosh.']);
        $transfer($shop->id, $warehouse->id, 12)->assertSessionHasErrors(['shortage' => "Runner Nero {$this->shoe->size->value}: te Dyqani rezultojnë 10, dalin 12."]);
    }

    public function test_the_report_and_its_csv_are_in_albanian_with_the_same_numbers()
    {
        $this->openTill($this->one, $this->arta);
        $this->actingAs($this->arta);
        $this->fill($this->one, $this->shoe);
        $this->sellCart($this->one);

        $this->get(route('reports.index', ['periodo' => 'settimana']))->assertInertia(fn (Assert $page) => $page
            ->where('period.label', 'nga 11/01/2027 deri më 17/01/2027')
            ->where('period.previous_label', 'nga 04/01/2027 deri më 06/01/2027 në orën 10:30')
            ->where('figures.net_cents', 8990)
            ->where('timeline.rows.2.label', fn (string $label) => str_contains($label, '13/01') && ! str_contains($label, 'mer ')));

        $csv = $this->get(route('reports.index', ['formato' => 'csv']))->streamedContent();
        $this->assertStringContainsString('Ora;Shitjet;"Nga këto me ndërrim";"Vlera e shitur";Kthimet;"Vlera e kthyer";"Arkëtimi neto"', $csv);
        $this->assertStringContainsString('Totali;1;0;89,90;0;0,00;89,90', $csv);

        $this->actingAs($this->marco);
        $csv = $this->get(route('reports.index', ['formato' => 'csv']))->streamedContent();
        $this->assertStringContainsString('Ora;Vendite;"Di cui da cambi";Venduto;Resi;Reso;"Incasso netto"', $csv);
    }

    public function test_the_context_of_a_text_is_never_shown()
    {
        $this->assertInstanceOf(ShopTranslator::class, app('translator'));
        $this->assertSame('Reso', __('Reso [valore]'));
        $this->assertSame('Vlera e kthyer', __('Reso [valore]', [], 'sq'));
    }
}
