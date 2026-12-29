<?php

namespace Tests\Feature\Till;

use App\Enums\LocationType;
use App\Models\Brand;
use App\Models\Cart;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Register;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleReturn;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use App\Services\PromotionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\IssuesInvoices;
use Tests\Concerns\MakesPromotions;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

/**
 * Le promozioni in cassa, nei resi, nei cambi e sui documenti.
 */
class PromotionSaleTest extends TestCase
{
    use ChecksStock, IssuesInvoices, MakesPromotions, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $giulia;

    private Register $one;

    private Variant $shoe;

    private Variant $boot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-01 09:00:00');
        $brand = Brand::factory()->create(['name' => 'Alba']);
        $this->shoe = Variant::factory()->for(Product::factory()->for($brand)->create(['name' => 'Runner', 'base_price_cents' => 8990]))->create(['color' => 'Bianco']);
        $this->boot = Variant::factory()->for(Product::factory()->for($brand)->create(['name' => 'Stivale', 'base_price_cents' => 12900]))->create();
        $this->travelTo('2026-12-10 09:00:00');
        $shop = Location::ofType(LocationType::Shop);
        $this->addStock($this->shoe, $shop, 20);
        $this->addStock($this->boot, $shop, 20);
        $this->one = Register::query()->orderBy('id')->firstOrFail();
        $this->giulia = User::factory()->create(['name' => 'Giulia']);
        $this->openTill($this->one, $this->giulia);
        $this->actingAs($this->giulia);
    }

    /** Vale alla fine di ogni prova. */
    protected function assertPostConditions(): void
    {
        $this->assertSalesMatchHistory();
        $this->assertPaymentsMatch();
        $this->assertStockMatchesMovements();
    }

    private function sale(int $qty = 1): Sale
    {
        $this->fill($this->one, $this->shoe, $qty);

        return $this->sellCart($this->one);
    }

    private function lastPage(): string
    {
        return $this->pages(File::get($this->printPath(PrintJob::query()->latest('id')->firstOrFail())))[0]['content'];
    }

    private function assertPageSeesWords(string $text): void
    {
        foreach (explode(' ', $text) as $word) {
            $this->assertPageSees($word, $this->lastPage());
        }
    }

    public function test_the_cart_shows_both_prices_the_name_and_the_total_saving()
    {
        $this->promote([$this->shoe->product], 20, '2026-12-10 09:00', '2026-12-20 00:00');
        $this->travel(1)->seconds();
        $this->fill($this->one, $this->shoe, 2);
        $this->fill($this->one, $this->boot);

        $this->getJson(route('till.cart.show', $this->one))
            ->assertJsonPath('state.cart.lines.1.price_cents', 7192)
            ->assertJsonPath('state.cart.lines.1.list_price_cents', 8990)
            ->assertJsonPath('state.cart.lines.1.promotion', 'Saldi')
            ->assertJsonPath('state.cart.lines.0.promotion', null)
            ->assertJsonPath('state.cart.total_cents', 2 * 7192 + 12900)
            ->assertJsonPath('state.cart.saved_cents', 2 * 1798)
            ->assertDontSee('cost');

        $sale = $this->sellCart($this->one);
        $this->assertDatabaseHas('sale_lines', [
            'sale_id' => $sale->id, 'variant_id' => $this->shoe->id, 'list_price_cents' => 8990, 'unit_price_cents' => 7192,
            'promotion_id' => Promotion::query()->sole()->id,
        ]);
        $this->assertDatabaseHas('sale_lines', ['variant_id' => $this->boot->id, 'list_price_cents' => 12900, 'unit_price_cents' => 12900, 'promotion_id' => null]);
        $this->get(route('sales.show', $sale))->assertInertia(fn (Assert $page) => $page->where('sale.lines.0.promotion', 'Saldi')->where('sale.lines.0.list_price_cents', 8990));
    }

    public function test_a_promotion_starting_or_ending_during_the_payment_asks_to_confirm_the_new_total()
    {
        $this->promote([$this->shoe->product], 20, '2026-12-10 10:00', '2026-12-10 11:00');

        foreach (['2026-12-10 09:59:59' => 7192, '2026-12-10 10:59:59' => 8990] as $second => $after) {
            $this->travelTo($second);
            $this->fill($this->one, $this->shoe);
            $payment = $this->payment($this->one);
            $this->travel(1)->seconds();
            $this->sell($this->one, $payment)->assertUnprocessable()->assertJson(['changed' => true]);
            $sale = $this->sell($this->one, $this->payment($this->one, ['client_uuid' => $payment['client_uuid']]))->assertOk()->json('sale.total_cents');
            $this->assertSame($after, $sale);
        }

        // Un secondo prima della fine lo sconto vale ancora, e l'ora della vendita lo dimostra.
        $this->travelTo('2026-12-10 10:59:59');
        $sale = $this->sale();
        $this->assertSame([7192, '10:59:59'], [$sale->total_cents, $sale->sold_at->format('H:i:s')]);
    }

    public function test_stopping_the_promotion_during_the_payment_asks_to_confirm_too()
    {
        $promotion = $this->promote([$this->shoe->product], 20, '2026-12-10 09:00', '2026-12-20 00:00');
        $this->travel(1)->seconds();
        $this->fill($this->one, $this->shoe);
        $payment = $this->payment($this->one);
        $this->travel(5)->seconds();
        app(PromotionService::class)->stop($promotion, $this->promoter());

        $this->travel(1)->seconds();
        $this->sell($this->one, $payment)->assertUnprocessable()->assertJson(['changed' => true]);
        $this->assertSame(8990, $this->sellCart($this->one)->total_cents);
    }

    public function test_a_suspended_cart_reports_a_promotion_started_or_ended_meanwhile()
    {
        $this->promote([$this->shoe->product], 20, '2026-12-10 10:00', '2026-12-10 11:00');
        $this->fill($this->one, $this->shoe);
        $resume = fn () => $this->postJson(route('till.cart.resume', [$this->one, Cart::query()->sole()]));

        $this->travelTo('2026-12-10 09:59:59');
        $this->postJson(route('till.cart.suspend', $this->one));
        $this->travelTo('2026-12-10 10:00:00');
        $resume()->assertJsonPath('state.cart.lines.0.old_price_cents', 8990)->assertJsonPath('state.cart.lines.0.price_cents', 7192);

        // Sospeso nel secondo esatto dell'inizio: il prezzo di allora era già scontato.
        $this->postJson(route('till.cart.suspend', $this->one));
        $resume()->assertJsonPath('state.cart.lines.0.old_price_cents', null);

        $this->postJson(route('till.cart.suspend', $this->one));
        $this->travelTo('2026-12-10 11:00:00');
        $resume()->assertJsonPath('state.cart.lines.0.old_price_cents', 7192)->assertJsonPath('state.cart.lines.0.price_cents', 8990);
    }

    public function test_a_return_refunds_the_price_paid_and_an_exchange_uses_the_price_of_now()
    {
        $this->promote([$this->shoe->product], 20, '2026-12-10 09:00', '2026-12-11 00:00');
        $this->travel(1)->seconds();
        $this->promote([$this->boot->product], 50, '2026-12-12 10:00', '2026-12-12 11:00', 'Stivali');
        $sale = $this->sale(2);

        $this->travelTo('2026-12-12 09:59:59');
        $return = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)]);
        $this->assertSame(7192, $return->total_cents);

        // Il cambio preparato un secondo prima dell'inizio non passa col prezzo vecchio.
        $lines = [$this->piece($sale, $this->shoe)];
        $draft = $this->draft($sale, $lines, [$this->boot->id => 1]);
        $this->travel(1)->seconds();
        $this->send($this->one, $draft)->assertUnprocessable()->assertJson(['changed' => true]);
        $this->getJson(route('returns.item', ['codice' => $this->boot->qr_code]))->assertJsonPath('item.price_cents', 6450)->assertJsonPath('item.list_price_cents', 12900)->assertJsonPath('item.promotion', 'Stivali');

        $exchange = $this->giveBack($this->one, $sale, $lines, [$this->boot->id => 1])->exchangeSale;
        $this->assertSame(6450, $exchange?->total_cents);
        $this->assertSame([12900, 6450], array_values($exchange->lines()->sole()->only(['list_price_cents', 'unit_price_cents'])));

        // Preparato in promozione e mandato quando è finita.
        $other = $this->sale();
        $draft = $this->draft($other, [$this->piece($other, $this->shoe)], [$this->boot->id => 1]);
        $this->travelTo('2026-12-12 11:00:00');
        $this->send($this->one, $draft)->assertUnprocessable()->assertJson(['changed' => true]);
        $this->assertSame(2, SaleReturn::query()->count());
    }

    public function test_the_receipt_shows_full_price_discount_and_price_paid()
    {
        $promotion = $this->promote([$this->shoe->product], 20, '2026-12-10 09:00', '2026-12-20 00:00', 'Festa');
        $this->travel(1)->seconds();
        $sale = $this->sale(2);

        foreach (['Prezzo pieno 2 × 89,90 €', '179,80 €', 'Sconto Festa', '−35,96 €', 'Prezzo pagato 2 × 71,92 €', '143,84 €', 'Risparmio in promozione'] as $text) {
            $this->assertPageSeesWords($text);
        }

        // In ristampa resta quella di allora, anche se la promozione è finita e il listino è cambiato.
        app(PromotionService::class)->stop($promotion, $this->promoter());
        app(PricingService::class)->setBasePrice($this->shoe->product, 5000, $this->promoter());
        $this->travel(5)->minutes();
        $this->postJson(route('till.reprint', [$this->one, $sale]))->assertOk();
        $this->assertPageSeesWords('Prezzo pagato 2 × 71,92 €');
        $this->assertPageDoesntSee('50,00', $this->lastPage());

        $this->fill($this->one, $this->boot);
        $this->sellCart($this->one);
        $this->assertPageDoesntSee('Risparmio', $this->lastPage());
        $this->assertPageDoesntSee('pieno', $this->lastPage());
    }

    public function test_the_invoice_is_based_on_the_price_paid_and_only_mentions_the_discount()
    {
        $this->fillCompany();
        $this->promote([$this->shoe->product], 20, '2026-12-10 09:00', '2026-12-20 00:00', 'Festa');
        $this->travel(1)->seconds();
        $this->fill($this->one, $this->shoe, 2);
        $this->fill($this->one, $this->boot);
        $invoice = $this->invoiceCart($this->one);

        // 143,84 + 129,00 = 272,84; IVA 22% scorporata: 49,20.
        $this->assertSame([['rate' => 22, 'taxable_cents' => 22364, 'vat_cents' => 4920, 'total_cents' => 27284]], array_map(
            fn (array $row) => ['rate' => $row['rate'], 'taxable_cents' => $row['taxable_cents'], 'vat_cents' => $row['vat_cents'], 'total_cents' => $row['total_cents']],
            $invoice->totals_data['vat'],
        ));
        [$shoe, $boot] = $invoice->lines_data;
        $this->assertSame([7192, 14384, 8990, 'Festa'], [$shoe['unit_price_cents'], $shoe['total_cents'], $shoe['list_price_cents'], $shoe['promotion']]);
        $this->assertArrayNotHasKey('promotion', $boot);
        $this->assertPageSeesWords('Prezzo pieno 89,90 €, sconto Festa −17,98 €');

        $sale = $invoice->sale;
        $note = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)])->creditNote;
        $this->assertSame([7192, 7192, 'Festa'], [$note->totals_data['total_cents'], $note->lines_data[0]['unit_price_cents'], $note->lines_data[0]['promotion']]);
        $this->actingAs($this->promoter())->get(route('invoices.show', Invoice::query()->firstOrFail()))->assertInertia(fn (Assert $page) => $page->where('invoice.lines.0.promotion', 'Festa'));
    }

    public function test_labels_print_the_chosen_price_with_the_lowest_of_the_30_days_before()
    {
        $this->promote([$this->shoe->product], 20, '2026-12-10 09:00', '2026-12-20 00:00');
        $this->travel(1)->seconds();
        $this->actingAs($this->promoter());
        $print = fn (Variant $variant, bool $promotion) => $this->post(route('labels.store'), [
            'printer_id' => Printer::query()->where('type', 'etichette')->sole()->id,
            'quantities' => [['variant_id' => $variant->id, 'qty' => 1]],
            'promotion_prices' => $promotion,
        ])->assertSessionHasNoErrors();

        $print($this->shoe, false);
        $this->assertPageSees('89,90 €', $this->lastPage());
        $this->assertPageDoesntSee('71,92', $this->lastPage());
        $this->assertPageDoesntSee('Minimo', $this->lastPage());

        $print($this->shoe, true);
        foreach (['89,90 €', '71,92 €', 'Minimo 30 gg prima: 89,90 €', $this->shoe->qr_code] as $text) {
            $this->assertPageSees($text, $this->lastPage());
        }

        $print($this->boot, true);
        $this->assertPageSees('129,00 €', $this->lastPage());
        $this->assertPageDoesntSee('Minimo', $this->lastPage());

        // Ripetendola dopo la fine esce il prezzo di adesso, cioè quello pieno.
        $this->travelTo('2026-12-20 00:00:00');
        $job = PrintJob::query()->where('promotion_prices', true)->orderBy('id')->firstOrFail();
        $this->post(route('prints.repeat', $job))->assertRedirect();
        $page = $this->pages(File::get($this->printPath($job->refresh())))[0]['content'];
        $this->assertPageSees('89,90 €', $page);
        $this->assertPageDoesntSee('71,92', $page);
    }

    public function test_a_used_promotion_cannot_disappear_from_the_sales()
    {
        $promotion = $this->promote([$this->shoe->product], 20, '2026-12-10 09:00', '2026-12-20 00:00');
        $this->travel(1)->seconds();
        $this->sale();
        $this->actingAs($this->promoter())->delete(route('promotions.destroy', $promotion))->assertRedirect();

        $this->assertModelExists($promotion);
        $this->assertSame($promotion->id, SaleLine::query()->sole()->promotion_id);
    }
}
