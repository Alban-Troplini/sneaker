<?php

namespace Tests\Concerns;

use App\Enums\LocationType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\EmailLog;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Register;
use App\Models\Size;
use App\Models\StockCount;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Variant;
use App\Services\RegisterSessionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Una giornata intera del negozio, dalle otto alle venti e trenta, passando
 * dalle stesse pagine che usa chi lavora: è la lista della prova generale.
 */
trait LivesADay
{
    use ChecksStock, IssuesInvoices, MakesPromotions, MakesReports, MakesReturns, UsesPrintFolder, UsesTill;

    protected User $boss;

    protected User $seller;

    protected Product $shoe;

    /** @var list<Variant> tre taglie della stessa scarpa */
    protected array $variants;

    protected function liveADay(string $day = '2027-01-11'): void
    {
        Mail::fake();
        $this->travelTo("{$day} 08:00:00");
        [$one, $two] = Register::query()->orderBy('id')->get()->all();
        $shop = Location::ofType(LocationType::Shop);
        $warehouse = Location::ofType(LocationType::Warehouse);
        $this->boss = User::factory()->admin()->create(['name' => 'Titolare']);
        $this->seller = User::factory()->pinOnly('482913')->create(['name' => 'Giulia']);
        $this->fillCompany();
        $this->fillMailbox();

        // Il catalogo, con la foto.
        $this->actingAs($this->boss);
        $category = Category::factory()->create();
        $sizes = Size::query()->where('size_system_id', $category->size_system_id)->orderBy('sort_order')->take(3)->get();
        $this->post(route('products.store'), [
            'name' => 'Corsa', 'brand_id' => Brand::factory()->create()->id, 'category_id' => $category->id,
            'base_price' => '89,90', 'vat_rate' => 22, 'active' => true,
            'photo' => UploadedFile::fake()->image('corsa.jpg', 60, 40),
        ])->assertSessionHasNoErrors();
        $this->shoe = Product::query()->sole();
        $this->variants = $sizes->map(fn (Size $size) => Variant::factory()->create(['product_id' => $this->shoe->id, 'color' => 'Nero', 'size_id' => $size->id]))->all();
        [$small, $medium, $large] = $this->variants;

        // Apertura delle casse.
        foreach ([$one, $two] as $register) {
            $this->postJson(route('till.open', $register), ['opening_cents' => 10000])->assertOk();
        }

        // Carico in magazzino, etichette, trasferimento in negozio.
        $this->travelTo("{$day} 08:30:00");
        $this->post(route('receipts.store'), [
            'supplier_id' => Supplier::factory()->create()->id, 'location_id' => $warehouse->id, 'document_no' => 'DDT 1', 'received_at' => $day,
            'items' => [['product_id' => $this->shoe->id, 'unit_cost' => '40,00', 'quantities' => $this->quantities([10, 10, 10])]],
        ])->assertSessionHasNoErrors();
        $receipt = GoodsReceipt::query()->sole();
        $this->post(route('receipts.confirm', $receipt))->assertRedirect(route('receipts.show', $receipt));
        $this->post(route('labels.store'), [
            'printer_id' => Printer::query()->where('type', 'etichette')->sole()->id, 'receipt_id' => $receipt->id,
            'quantities' => $this->quantities([10, 10, 10]), 'promotion_prices' => false,
        ])->assertSessionHasNoErrors();
        $this->post(route('transfers.store'), [
            'from_location_id' => $warehouse->id, 'to_location_id' => $shop->id, 'quantities' => $this->quantities([6, 6, 6]),
        ])->assertSessionHasNoErrors();

        // La venditrice: contanti, carta e misto.
        $this->post(route('pin.change'));
        $this->post(route('pin.store'), ['user_id' => $this->seller->id, 'pin' => '482913', 'register_id' => $one->id])->assertRedirect(route('home'));
        $this->travelTo("{$day} 10:00:00");
        $this->fill($one, $small);
        $cash = $this->sellCart($one, ['cash_received_cents' => 10000]);
        $this->fill($one, $medium, 2);
        $this->sellCart($one, ['card_cents' => 17980]);
        $this->fill($two, $large);
        $mixed = $this->sellCart($two, ['card_cents' => 5000]);

        // Una promozione comincia da sola a mezzogiorno.
        $this->promote([$this->shoe], 20, "{$day} 12:00", "{$day} 23:00");
        $this->travelTo("{$day} 12:05:00");
        $this->fill($one, $small);
        $promoted = $this->sellCart($one);
        $this->assertSame(7192, $promoted->total_cents);

        // Fattura stampata e inviata.
        $this->fill($two, $medium);
        $this->sellWithInvoice($two, ['email_invoice' => true])->assertOk();
        $invoice = Invoice::query()->sole();
        $this->assertSame([1, 2027], [$invoice->number, $invoice->year]);

        // Un reso, un cambio e un reso della vendita fatturata.
        $this->travelTo("{$day} 16:00:00");
        $this->giveBack($one, $cash, [$this->piece($cash, $small)]);
        $this->giveBack($two, $mixed, [$this->piece($mixed, $large)], [$small->id => 1]);
        $this->giveBack($two, $invoice->sale, [$this->piece($invoice->sale, $medium, reason: 'difetto', condition: 'difettoso')]);

        // Il servizio di stampa ha fatto il suo lavoro.
        foreach (PrintJob::query()->get() as $job) {
            $this->assertFileExists($this->printPath($job));
            $this->moveTo('stampati', $job);
        }

        // Rettifica e inventario.
        $this->travelTo("{$day} 18:00:00");
        $this->post(route('pin.change'));
        $this->actingAs($this->boss);
        $this->post(route('adjustments.store'), [
            'location_id' => $shop->id, 'direction' => 'togli', 'motive' => 'Scatola rovinata', 'quantities' => [['variant_id' => $large->id, 'qty' => 1]],
        ])->assertSessionHasNoErrors();
        $this->post(route('stock-counts.store'), ['location_id' => $warehouse->id])->assertSessionHasNoErrors();
        $count = StockCount::query()->sole();
        $this->put(route('stock-counts.update', $count), ['quantities' => $this->quantities([4, 3, 4])])->assertSessionHasNoErrors();
        $this->post(route('stock-counts.confirm', $count));

        // Chiusura: la seconda cassa ha un euro in meno.
        $this->travelTo("{$day} 20:30:00");
        $sessions = app(RegisterSessionService::class);
        $this->closeTill($sessions->current($one), $this->boss);
        $this->closeTill($sessions->current($two), $this->boss, -100);
        $this->travelTo("{$day} 20:45:00");
    }

    protected function assertTheDayAddsUp(string $day = '2027-01-11'): void
    {
        $this->assertStockMatchesMovements();
        $this->assertPaymentsMatch();
        $this->assertSalesMatchHistory();
        $total = $this->assertReportMatches($this->range($day));
        $this->assertEqualsClosings($this->range($day));
        $this->assertSame([6, 3], [$total->sales, $total->returns]);

        // Due scarpe a prezzo pieno restano vendute, più quella in promozione e quella del cambio.
        $this->assertSame(2 * 8990 + 2 * 7192, $total->netCents());
        $this->assertSame(['fattura', 'nota_di_credito'], DB::table('invoices')->where(['year' => 2027, 'number' => 1])->orderBy('type')->pluck('type')->all());
        $this->assertSame(1, EmailLog::query()->count());

        // In magazzino 4, 3 e 4 dopo l'inventario; in negozio ciò che è rimasto; una difettosa.
        $locations = [LocationType::Warehouse, LocationType::Shop, LocationType::Defective];
        $stock = array_map(fn (LocationType $type) => array_map(fn (Variant $variant) => $this->stock($variant, Location::ofType($type)), $this->variants), $locations);
        $this->assertSame([[4, 3, 4], [4, 3, 5], [0, 1, 0]], $stock);
    }

    /**
     * @param  list<int>  $pieces  per ogni taglia
     * @return list<array{variant_id: int, qty: int}>
     */
    private function quantities(array $pieces): array
    {
        return array_map(fn (Variant $variant, int $qty) => ['variant_id' => $variant->id, 'qty' => $qty], $this->variants, $pieces);
    }
}
