<?php

namespace Tests\Feature\Printing;

use App\Enums\PrintedDocument;
use App\Enums\PrintStatus;
use App\Models\Brand;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use App\Services\PrintService;
use App\Support\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class ReceiptPrintingTest extends TestCase
{
    use RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $seller;

    private Register $one;

    private Variant $shoe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::factory()->create(['name' => 'Giulia']);
        $this->actingAs($this->seller);
        $this->one = Register::query()->orderBy('id')->firstOrFail();
        $product = Product::factory()->for(Brand::factory()->create(['name' => 'Alba']))->create(['name' => 'Runner', 'base_price_cents' => 8990]);
        $this->shoe = Variant::factory()->for($product)->create(['color' => 'Bianco']);
        $this->openTill($this->one, $this->seller);
    }

    /** @param  array<string, mixed>  $changes */
    private function charge(array $changes = []): TestResponse
    {
        $this->fill($this->one, $this->shoe, 2);

        return $this->sell($this->one, $this->payment($this->one, $changes))->assertOk();
    }

    private function reprint(Sale $sale): TestResponse
    {
        return $this->postJson(route('till.reprint', [$this->one, $sale]));
    }

    public function test_the_receipt_has_everything_and_fits_the_paper()
    {
        $this->travelTo('2026-12-29 11:42:00');
        $this->charge(['card_cents' => 10000, 'cash_received_cents' => 10000])->assertJsonPath('receipt', ['printer' => 'Ricevute', 'problem' => null]);
        $sale = Sale::query()->sole();
        $job = PrintJob::query()->sole();

        $this->assertSame([PrintedDocument::Receipt, $sale->id, 1], [$job->document_type, $job->document_id, $job->pages()]);
        $this->assertMatchesRegularExpression('/^'.$this->one->receipt_printer_id.'_\d{14}_[a-z0-9]{6}\.pdf$/', $job->file_name);
        $page = $this->pages(File::get($this->printPath($job)));
        $this->assertCount(1, $page);
        $this->assertSame(80.0, $page[0]['width']);

        foreach ([
            'Documento non fiscale', '29/12/2026 11:42', 'Cassa 1', 'Venditore: Giulia', 'Alba Runner', 'Bianco, taglia',
            '2 × 89,90 €', '179,80 €', 'Pagato in contanti', '79,80 €', 'Pagato con carta', '100,00 €', 'Contanti ricevuti', 'Resto', '20,20 €', $sale->code,
        ] as $text) {
            // Una riga può andare a capo, ma ogni parola c'è.
            foreach (explode(' ', $text) as $word) {
                $this->assertPageSees($word, $page[0]['content']);
            }
        }
    }

    public function test_the_paper_grows_with_the_articles()
    {
        $this->charge();
        $short = $this->pages(File::get($this->printPath(PrintJob::query()->sole())))[0]['height'];

        foreach (range(1, 12) as $number) {
            // Con una marca lunga il nome andrebbe a capo a metà di "Modello 12".
            $product = Product::factory()->for($this->shoe->product->brand)->create(['name' => "Modello {$number} ".str_repeat('lunghissimo', 8)]);
            $this->fill($this->one, Variant::factory()->for($product)->create());
        }
        $this->sellCart($this->one);

        $pages = $this->pages(File::get($this->printPath(PrintJob::query()->latest('id')->firstOrFail())));
        $this->assertCount(1, $pages);
        $this->assertGreaterThan($short + 12 * 15, $pages[0]['height']);
        $this->assertPageSees('Modello 12', $pages[0]['content']);
    }

    public function test_a_card_sale_has_no_change()
    {
        $this->charge(['card_cents' => 17980]);
        $content = $this->pages(File::get($this->printPath(PrintJob::query()->sole())))[0]['content'];

        $this->assertPageSees('Pagato con carta', $content);
        $this->assertPageDoesntSee('Resto', $content);
        $this->assertPageDoesntSee('contanti', $content);
    }

    public function test_a_print_that_fails_leaves_the_sale_and_is_repeated()
    {
        File::deleteDirectory($this->folder);
        $response = $this->charge();
        $sale = Sale::query()->sole();

        $this->assertStringContainsString('non esiste o non si raggiunge', $response->json('receipt.problem'));
        $response->assertJsonPath('state.cart', null);
        $this->assertSame(PrintStatus::Failed, PrintJob::query()->sole()->status);
        $this->assertNotNull($this->reprint($sale)->assertOk()->json('receipt.problem'));

        File::makeDirectory($this->folder);
        $this->reprint($sale)->assertOk()->assertJsonPath('receipt.problem', null);

        $this->assertSame(PrintStatus::Pending, PrintJob::query()->sole()->status);
        $this->assertCount(1, $this->waitingFiles());
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_a_register_without_a_working_printer_sells_anyway()
    {
        $this->one->update(['receipt_printer_id' => null]);
        $this->charge()->assertJsonPath('receipt.problem', 'Cassa 1 non ha una stampante per le ricevute.');
        $this->assertDatabaseCount('print_jobs', 0);

        $printer = Printer::query()->where('type', 'ricevute')->sole();
        $printer->update(['active' => false]);
        $this->one->update(['receipt_printer_id' => $printer->id]);
        $this->assertStringContainsString('disattivata', $this->charge()->json('receipt.problem'));

        $printer->update(['active' => true]);
        foreach (Sale::query()->get() as $sale) {
            $this->reprint($sale)->assertJsonPath('receipt.problem', null);
        }
        $this->assertDatabaseCount('print_jobs', 2);
    }

    public function test_the_reprint_never_leaves_two_files_waiting()
    {
        $this->charge();
        $sale = Sale::query()->sole();
        $first = PrintJob::query()->sole()->file_name;

        $this->assertStringContainsString('già in attesa', $this->reprint($sale)->json('receipt.problem'));
        $this->assertSame([$first], $this->waitingFiles());

        // Il servizio di stampa è fermo: riparte la stessa stampa, senza doppioni.
        $this->travel(3)->minutes();
        $this->reprint($sale)->assertJsonPath('receipt.problem', null);
        $this->assertCount(1, $this->waitingFiles());
        $this->assertNotSame([$first], $this->waitingFiles());

        $this->moveTo(PrintService::PRINTED, PrintJob::query()->sole());
        $this->reprint($sale)->assertJsonPath('receipt.problem', null);
        $this->assertDatabaseCount('print_jobs', 2);
    }

    public function test_the_reprint_keeps_the_prices_of_the_sale()
    {
        $this->charge();
        $this->moveTo(PrintService::PRINTED, PrintJob::query()->sole());
        app(PricingService::class)->setBasePrice($this->shoe->product, 100, $this->seller);

        $this->reprint(Sale::query()->sole());

        $content = $this->pages(File::get($this->printPath(PrintJob::query()->latest('id')->firstOrFail())))[0]['content'];
        $this->assertPageSees('179,80 €', $content);
        $this->assertPageDoesntSee('1,00 €', $content);
    }

    public function test_the_admin_finds_receipts_among_the_prints()
    {
        app(ShopSettings::class)->setPrintFolder($this->folder.'-spenta');
        $this->charge();
        $sale = Sale::query()->sole();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page
            ->where('jobs.0.document', 'ricevuta')
            ->where('jobs.0.document_id', $sale->id)
            ->where('jobs.0.sale_code', $sale->code)
            ->where('jobs.0.pages', 1)
            ->where('jobs.0.status', 'errore'));

        app(ShopSettings::class)->setPrintFolder($this->folder);
        $this->post(route('prints.repeat', PrintJob::query()->sole()))->assertRedirect(route('prints.index'));
        $this->assertCount(1, $this->waitingFiles());
    }
}
