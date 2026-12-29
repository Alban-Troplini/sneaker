<?php

namespace Tests\Feature\Printing;

use App\Enums\LocationType;
use App\Enums\PrintStatus;
use App\Models\Brand;
use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use App\Services\PrintService;
use App\Support\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\UsesPrintFolder;
use Tests\TestCase;

class LabelPrintingTest extends TestCase
{
    use ChecksStock, RefreshDatabase, UsesPrintFolder;

    private User $admin;

    private Printer $printer;

    private Product $product;

    private Variant $black;

    private Variant $white;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->printer = Printer::query()->where('type', 'etichette')->sole();
        $this->product = Product::factory()
            ->for(Brand::factory()->create(['name' => 'Nike']))
            ->create(['name' => 'Air Max']);
        app(PricingService::class)->setBasePrice($this->product, 12990, $this->admin);
        $this->black = Variant::factory()->for($this->product)->create(['color' => 'Nero']);
        $this->white = Variant::factory()->for($this->product)->create(['color' => 'Bianco']);
    }

    /**
     * @param  array<int, int>  $quantities  pezzi per id della variante
     */
    private function receive(array $quantities, bool $confirm = true): GoodsReceipt
    {
        $supplier = Supplier::query()->first() ?? Supplier::factory()->create(['name' => 'Fornitore Segreto']);
        $rows = fn (array $quantities) => array_map(
            fn (int $id, int $qty) => ['variant_id' => $id, 'qty' => $qty], array_keys($quantities), $quantities,
        );

        $this->post(route('receipts.store'), [
            'supplier_id' => $supplier->id,
            'location_id' => Location::ofType(LocationType::Warehouse)->id,
            'document_no' => 'DDT 12',
            'received_at' => today()->toDateString(),
            'items' => [
                ['unit_cost' => '43,21', 'quantities' => $rows($quantities)],
                // La stessa taglia a un altro costo: un pezzo in più.
                ['unit_cost' => '41,00', 'quantities' => $rows([$this->black->id => 1])],
            ],
        ])->assertSessionHasNoErrors();

        $receipt = GoodsReceipt::query()->latest('id')->firstOrFail();

        if ($confirm) {
            $this->post(route('receipts.confirm', $receipt))->assertInertiaFlash('toast.type', 'success');
        }

        return $receipt->refresh();
    }

    /**
     * @param  list<array{variant_id: int, qty: int|string|null}>  $quantities
     * @param  array<string, mixed>  $changes
     */
    private function print(array $quantities, array $changes = []): TestResponse
    {
        return $this->post(route('labels.store'), [
            'printer_id' => $this->printer->id,
            'quantities' => $quantities,
            ...$changes,
        ]);
    }

    /** Il criterio di fine della tappa 8. */
    public function test_a_confirmed_receipt_creates_the_pdf_with_the_right_labels()
    {
        app(PricingService::class)->setVariantPrice($this->white, 124950, $this->admin);
        $receipt = $this->receive([$this->black->id => 2, $this->white->id => 1]);

        // La pagina propone un'etichetta per pezzo; quello che propone si manda così com'è.
        $proposed = $this->get(route('labels.create', ['carico' => $receipt->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('labels/form')
                ->where('receipt_id', $receipt->id)
                ->has('products', 1)
                ->has('printers', 1))
            ->inertiaProps('quantities');
        $this->assertEqualsCanonicalizing(
            [['variant_id' => $this->black->id, 'qty' => 3], ['variant_id' => $this->white->id, 'qty' => 1]],
            $proposed,
        );

        $this->print($proposed, ['receipt_id' => $receipt->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('prints.index'))
            ->assertInertiaFlash('toast.type', 'success');

        $job = PrintJob::query()->sole();
        $this->assertSame([$job->file_name], $this->waitingFiles());
        $this->assertMatchesRegularExpression("/^{$this->printer->id}_\d{14}_[a-z0-9]{6}\.pdf$/", $job->file_name);
        $this->assertSame(PrintStatus::Pending, $job->status);
        $this->assertSame($receipt->id, $job->document_id);
        $this->assertSame($this->admin->id, $job->user_id);

        $pages = $this->pages((string) file_get_contents($this->printPath($job)));
        $this->assertCount(4, $pages);

        foreach ($pages as $i => $page) {
            // In ordine di colore: prima quella bianca, poi le tre nere.
            [$variant, $price, $color] = $i === 0
                ? [$this->white, '1.249,50 €', 'Bianco']
                : [$this->black, '129,90 €', 'Nero'];

            $this->assertSame([50.0, 30.0], [$page['width'], $page['height']]);
            foreach (['NIKE', 'Air Max', $color, "Tg. {$variant->size->value}", $price, $variant->qr_code] as $text) {
                $this->assertPageSees($text, $page['content']);
            }
            foreach (['Fornitore', '43,21', '41,00', 'DDT'] as $secret) {
                $this->assertPageDoesntSee($secret, $page['content']);
            }
        }
        $this->assertStockMatchesMovements();
    }

    public function test_a_missing_folder_never_cancels_a_receipt_and_the_print_can_be_repeated()
    {
        rmdir($this->folder);
        $receipt = $this->receive([$this->black->id => 2]);

        $this->print([['variant_id' => $this->black->id, 'qty' => 3]], ['receipt_id' => $receipt->id])
            ->assertRedirect(route('prints.index'))
            ->assertInertiaFlash('toast.type', 'error');

        $job = PrintJob::query()->sole();
        $this->assertSame(PrintStatus::Failed, $job->status);
        $this->assertSame("La cartella di stampa {$this->folder} non esiste o non si raggiunge.", $job->error);
        $this->assertTrue($receipt->refresh()->isConfirmed());
        $this->assertSame(3, $this->stock($this->black, $receipt->location));
        $this->assertStockMatchesMovements();

        mkdir($this->folder);
        $this->post(route('prints.repeat', $job))->assertInertiaFlash('toast.type', 'success');

        $this->assertSame([PrintStatus::Pending, null], [$job->refresh()->status, $job->error]);
        $this->assertCount(3, $this->pages((string) file_get_contents($this->printPath($job))));
    }

    public function test_labels_can_be_printed_for_chosen_articles()
    {
        $this->get(route('labels.create'))->assertInertia(fn (Assert $page) => $page
            ->where('receipt_id', null)
            ->where('products', [])
            ->where('quantities', [])
            ->where('printers.0.paper_width_mm', 50));

        $this->print([['variant_id' => $this->white->id, 'qty' => '2'], ['variant_id' => $this->black->id, 'qty' => '']])
            ->assertSessionHasNoErrors();

        $job = PrintJob::query()->sole();
        $this->assertNull($job->document_id);
        // MySQL riordina le chiavi del JSON.
        $this->assertEquals([['variant_id' => $this->white->id, 'qty' => 2]], $job->labels);
        $this->assertCount(2, $this->pages((string) file_get_contents($this->printPath($job))));
    }

    public function test_the_paper_of_the_printer_decides_the_page()
    {
        $this->printer->update(['paper_width_mm' => 60, 'paper_height_mm' => 40]);

        $job = app(PrintService::class)->printLabels($this->printer->refresh(), [$this->black->id => 1], $this->admin);

        $page = $this->pages((string) file_get_contents($this->printPath($job)))[0];
        $this->assertSame([60.0, 40.0], [$page['width'], $page['height']]);
    }

    public function test_long_names_are_shortened_but_size_and_price_are_whole()
    {
        $this->product->update(['name' => str_repeat('Scarponcino impermeabile ', 10)]);
        $this->product->brand->update(['name' => str_repeat('W', 255)]);
        $this->black->update(['color' => str_repeat('M', 50)]);
        $this->black->size->update(['value' => 'Taglia lunga 20 car.']);
        app(PricingService::class)->setBasePrice($this->product, 999999999, $this->admin);

        $job = app(PrintService::class)->printLabels($this->printer, [$this->black->id => 1], $this->admin);

        $content = $this->pages((string) file_get_contents($this->printPath($job)))[0]['content'];
        $this->assertPageSees('…', $content);
        $this->assertPageDoesntSee(str_repeat('M', 50), $content);
        $this->assertPageSees('Tg. Taglia lunga 20 car.', $content);
        $this->assertPageSees('9.999.999,99 €', $content);
    }

    public function test_an_unconfirmed_receipt_has_no_labels()
    {
        $receipt = $this->receive([$this->black->id => 2], confirm: false);

        $this->get(route('labels.create', ['carico' => $receipt->id]))->assertNotFound();
        $this->print([['variant_id' => $this->black->id, 'qty' => 1]], ['receipt_id' => $receipt->id])->assertSessionHasErrors('receipt_id');

        $this->assertDatabaseCount('print_jobs', 0);
        $this->assertSame([], $this->waitingFiles());
    }

    public function test_a_variant_no_longer_sold_is_still_proposed_with_its_receipt()
    {
        $receipt = $this->receive([$this->white->id => 1]);
        $this->white->update(['active' => false]);
        $this->white->stockLevels()->update(['qty' => 0]);

        $this->get(route('labels.create', ['carico' => $receipt->id]))
            ->assertInertia(fn (Assert $page) => $page->has('products.0.variants', 2));
    }

    public function test_wrong_values_are_refused()
    {
        $one = [['variant_id' => $this->black->id, 'qty' => 1]];
        $receipts = Printer::query()->where('type', 'ricevute')->sole();
        $max = PrintService::MAX_LABELS;

        $this->print($one, ['printer_id' => ''])->assertSessionHasErrors('printer_id');
        $this->print($one, ['printer_id' => $receipts->id])->assertSessionHasErrors('printer_id');
        $this->print($one, ['receipt_id' => 99])->assertSessionHasErrors('receipt_id');
        $this->print([])->assertSessionHasErrors(['quantities' => 'Scrivi quante etichette vuoi stampare.']);
        $this->print([['variant_id' => $this->black->id, 'qty' => -1]])->assertSessionHasErrors('quantities.0.qty');
        $this->print([['variant_id' => 99999, 'qty' => 1]])->assertSessionHasErrors('quantities.0.variant_id');
        $this->print([['variant_id' => $this->black->id, 'qty' => $max + 1]])->assertSessionHasErrors('quantities');
        $this->printer->update(['active' => false]);
        $this->print($one)->assertSessionHasErrors('printer_id');

        $this->assertDatabaseCount('print_jobs', 0);
    }

    public function test_pages_do_not_send_costs_or_suppliers()
    {
        $receipt = $this->receive([$this->black->id => 2]);
        $this->print([['variant_id' => $this->black->id, 'qty' => 2]], ['receipt_id' => $receipt->id]);

        foreach ([route('labels.create', ['carico' => $receipt->id]), route('prints.index')] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('Fornitore Segreto')
                ->assertDontSee('4321')
                ->assertDontSee('avg_cost');
        }
    }

    public function test_the_default_folder_is_used_until_it_is_changed()
    {
        $this->assertSame($this->folder, app(ShopSettings::class)->printFolder());
        $this->assertDatabaseHas('settings', ['value' => $this->folder]);
        $this->app['db']->table('settings')->delete();
        $this->assertSame('C:\scontrini', app(ShopSettings::class)->printFolder());
    }
}
