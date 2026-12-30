<?php

namespace Tests\Feature\Invoices;

use App\Enums\LocationType;
use App\Enums\PrintedDocument;
use App\Enums\PrintStatus;
use App\Models\Brand;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Register;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Models\Variant;
use App\Services\InvoiceService;
use App\Services\PricingService;
use App\Services\PrintService;
use App\Support\InvoiceFields;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use RuntimeException;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\IssuesInvoices;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use ChecksStock, IssuesInvoices, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $seller;

    private User $admin;

    private Register $one;

    private Register $two;

    private Variant $shoe;

    private Variant $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 17:42:00');
        $this->seller = User::factory()->create(['name' => 'Giulia', 'email' => 'giulia@example.com']);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->seller);
        [$this->one, $this->two] = Register::query()->orderBy('id')->get()->all();
        $brand = Brand::factory()->create(['name' => 'Alba']);
        $this->shoe = Variant::factory()->for(Product::factory()->for($brand)->create(['name' => 'Runner', 'base_price_cents' => 8990]))->create();
        $this->book = Variant::factory()->for(Product::factory()->for($brand)->create(['name' => 'Guida', 'base_price_cents' => 1490, 'vat_rate' => 4]))->create();
        $shop = Location::ofType(LocationType::Shop);
        $this->addStock($this->shoe, $shop, 50);
        $this->addStock($this->book, $shop, 50);
        $this->openTill($this->one, $this->seller);
        $this->openTill($this->two, $this->seller);
        $this->fillCompany();
    }

    private function pdf(Invoice $invoice): string
    {
        return implode("\n", array_column($this->pages(app(PrintService::class)->invoicePdf($invoice)), 'content'));
    }

    private function assertNothingSaved(): void
    {
        foreach (['sales', 'sale_lines', 'payments', 'invoices', 'document_sequences', 'print_jobs', 'email_logs', 'jobs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertStockMatchesMovements();
    }

    public function test_a_sale_with_an_invoice_saves_everything_as_it_is_now()
    {
        $this->shoe->forceFill(['avg_cost' => '43.2100'])->save();
        $this->fill($this->one, $this->shoe, 2);
        $this->fill($this->one, $this->book);

        $this->sellWithInvoice($this->one, ['card_cents' => 10000, 'customer' => $this->company(['vat_number' => 'IT 123 456 789 03', 'province' => 'mi', 'email' => ' Cliente@Esempio.it '])])
            ->assertOk()
            ->assertJsonPath('receipt', null)
            ->assertJsonPath('invoice.label', '1/2027')
            ->assertJsonPath('invoice.customer', 'Studio Esempio S.r.l.')
            ->assertJsonPath('invoice.print', ['printer' => 'Fatture', 'problem' => null])
            ->assertJsonPath('invoice.sending', null);

        $sale = Sale::query()->sole();
        $invoice = Invoice::query()->sole();
        $this->assertSame([$sale->id, 1, 2027, $this->seller->id], [$invoice->sale_id, $invoice->number, $invoice->year, $invoice->user_id]);
        $this->assertEquals([
            'total_cents' => 19470,
            'vat' => [
                ['rate' => 22, 'taxable_cents' => 14738, 'vat_cents' => 3242, 'total_cents' => 17980],
                ['rate' => 4, 'taxable_cents' => 1433, 'vat_cents' => 57, 'total_cents' => 1490],
            ],
            'payments' => [['method' => 'contanti', 'amount_cents' => 9470], ['method' => 'carta', 'amount_cents' => 10000]],
            'sale' => ['code' => $sale->code, 'sold_at' => '2027-01-12 17:42:00', 'register' => 'Cassa 1'],
        ], $invoice->totals_data);
        $this->assertSame(['12345678903', 'MI', 'cliente@esempio.it', 'IT'], [
            $invoice->customer()->vat_number, $invoice->customer()->province, $invoice->customer()->email, $invoice->customer()->country,
        ]);
        $this->assertStringNotContainsString('43.21', (string) json_encode($invoice->getAttributes()));
        $this->assertStockMatchesMovements();

        $job = PrintJob::query()->sole();
        $this->assertSame([PrintedDocument::Invoice, $invoice->id, $this->one->invoice_printer_id], [$job->document_type, $job->document_id, $job->printer_id]);
        $this->assertSame([$job->file_name], $this->waitingFiles());
    }

    public function test_the_receipt_is_printed_too_only_when_asked()
    {
        $this->fill($this->one, $this->shoe);
        $this->sellWithInvoice($this->one, ['print_receipt' => true])->assertJsonPath('receipt.problem', null);
        $this->fill($this->one, $this->shoe);
        $this->sellWithInvoice($this->one, ['print_invoice' => false])->assertJsonPath('receipt', null)->assertJsonPath('invoice.print', null);

        $this->assertSame(1, PrintJob::query()->where('document_type', PrintedDocument::Receipt)->count());
        $this->assertSame(1, PrintJob::query()->where('document_type', PrintedDocument::Invoice)->count());

        // Senza cliente resta la ricevuta di sempre.
        $this->fill($this->one, $this->shoe);
        $this->sell($this->one, $this->payment($this->one))->assertJsonPath('invoice', null)->assertJsonPath('receipt.problem', null);
        $this->assertDatabaseCount('invoices', 2);
    }

    public function test_numbers_are_consecutive_and_start_again_every_year()
    {
        foreach ([$this->one, $this->two, $this->one] as $index => $register) {
            $this->fill($register, $this->shoe);
            $this->assertSame(($index + 1).'/2027', $this->invoiceCart($register)->label());
        }

        $this->travelTo('2027-12-31 23:59:59');
        $this->fill($this->one, $this->shoe);
        $this->assertSame('4/2027', $this->invoiceCart($this->one)->label());

        $this->travelTo('2028-01-01 00:00:01');
        $this->fill($this->one, $this->shoe);
        $this->assertSame('1/2028', $this->invoiceCart($this->one)->label());
        $this->fill($this->two, $this->shoe);
        $this->assertSame('2/2028', $this->invoiceCart($this->two)->label());
    }

    public function test_an_error_halfway_leaves_no_sale_and_no_missing_number()
    {
        $this->fill($this->one, $this->shoe);
        $payment = $this->payment($this->one, ['customer' => $this->company()]);
        // L'ultimo passo: vendita, movimenti e numero sono già scritti.
        Invoice::created(fn () => throw new RuntimeException('Guasto di prova'));

        $this->sell($this->one, $payment)->assertServerError();

        Invoice::flushEventListeners();
        $this->assertNothingSaved();
        $this->sell($this->one, $payment)->assertOk()->assertJsonPath('invoice.label', '1/2027');
    }

    public function test_the_same_request_never_makes_a_second_invoice()
    {
        $this->fill($this->one, $this->shoe);
        $payment = $this->payment($this->one, ['customer' => $this->company(), 'print_invoice' => true]);

        $first = $this->sell($this->one, $payment)->assertOk();
        $second = $this->sell($this->one, $payment)->assertOk();

        $this->assertSame($first->json('invoice.id'), $second->json('invoice.id'));
        foreach (['sales', 'invoices', 'print_jobs'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $this->assertDatabaseHas('document_sequences', ['type' => 'fattura', 'year' => 2027, 'last_number' => 1]);
    }

    public function test_without_company_data_there_is_no_invoice_but_the_receipt_works()
    {
        $this->fillCompany(['vat_number' => null, 'zip' => null]);
        $this->fill($this->one, $this->shoe);

        $this->get(route('till.show'))->assertInertia(fn (Assert $page) => $page->where('invoicing.missing', ['CAP', 'partita IVA']));
        $message = $this->sellWithInvoice($this->one)->assertUnprocessable()->json('message');
        $this->assertStringContainsString('manca: CAP, partita IVA', $message);
        $this->assertNothingSaved();

        $this->sell($this->one, $this->payment($this->one))->assertOk()->assertJsonPath('receipt.problem', null);
    }

    public function test_an_issued_invoice_cannot_change()
    {
        $this->fill($this->one, $this->shoe);
        $invoice = $this->invoiceCart($this->one);

        foreach ([fn () => $invoice->forceFill(['number' => 9])->save(), fn () => $invoice->delete()] as $change) {
            try {
                $change();
                $this->fail('La fattura è cambiata.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('non si modifica', $exception->getMessage());
            }
        }
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'number' => 1]);
    }

    public function test_a_sale_has_one_invoice_even_in_the_database()
    {
        $this->fill($this->one, $this->shoe);
        $invoice = $this->invoiceCart($this->one);

        $again = app(InvoiceService::class)->issueLater($invoice->sale, InvoiceFields::customer($this->person()), $this->admin);

        $this->assertTrue($again->is($invoice));
        $this->assertFalse($again->wasRecentlyCreated);
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('invoices')->insert([...(array) DB::table('invoices')->first(), 'id' => 99, 'number' => 2]);
    }

    public function test_wrong_customer_data_is_explained_field_by_field()
    {
        $check = fn (array $data) => $this->postJson(route('till.customer'), $data);

        $check($this->company([
            'vat_number' => '12345678901', 'zip' => '2010', 'province' => 'XX', 'sdi_code' => 'ABC123', 'email' => 'cliente.esempio.it', 'pec' => 'x@', 'address' => '',
        ]))->assertUnprocessable()->assertJsonPath('errors', [
            'vat_number' => ['Partita IVA non valida: controlla le 11 cifre.'],
            'address' => ['Scrivi via e numero civico.'],
            'zip' => ['Il CAP ha 5 cifre.'],
            'province' => ['Usa la sigla, per esempio MI.'],
            'sdi_code' => ['Servono 7 caratteri: ne hai scritti 6. I codici di 6 sono della Pubblica Amministrazione, che da qui non si fattura.'],
            'pec' => ['PEC non valida: controlla che ci siano la chiocciola e il dominio, per esempio nome@pec.it.'],
            'email' => ['Email non valida: controlla che ci siano la chiocciola e il dominio, per esempio nome@esempio.it.'],
        ]);
        $check($this->company(['vat_number' => '123']))->assertJsonPath('errors.vat_number', ['La partita IVA ha 11 cifre: ne hai scritte 3.']);
        $check($this->company(['vat_number' => '']))->assertJsonPath('errors.vat_number', ['Scrivi la partita IVA oppure il codice fiscale.']);
        $check($this->person(['tax_code' => 'RSSMRA85T10A562T']))->assertJsonPath('errors.tax_code', ['Codice fiscale non valido: controlla lettere e numeri.']);
        $check($this->person(['tax_code' => '12345678903']))->assertJsonPath('errors.tax_code', ['Il codice fiscale ha 16 caratteri: ne hai scritti 11.']);
        $check($this->person(['tax_code' => '', 'first_name' => ' ']))->assertJsonPath('errors.tax_code', ['Scrivi il codice fiscale.'])->assertJsonPath('errors.first_name', ['Scrivi il nome.']);
        $check(['kind' => 'altro'])->assertJsonPath('errors.kind', ['Scegli se il cliente è un privato o un\'azienda.']);

        // Un'associazione può avere solo il codice fiscale; un privato non ha partita IVA né codice destinatario.
        $check($this->company(['vat_number' => '', 'tax_code' => '01234567897', 'sdi_code' => '']))->assertOk()->assertJsonPath('customer.sdi_code', '0000000');
        $check($this->person(['vat_number' => 'x', 'sdi_code' => 'x', 'name' => 'x', 'tax_code' => 'rss mra 85t10 a562s']))->assertOk()
            ->assertJsonPath('customer_name', 'Mario Prova')
            ->assertJsonPath('customer.tax_code', 'RSSMRA85T10A562S')
            ->assertJsonPath('customer.vat_number', null)
            ->assertJsonPath('customer.name', null);

        // Anche l'incasso controlla: la pagina non basta.
        $this->fill($this->one, $this->shoe);
        $this->sellWithInvoice($this->one, ['customer' => $this->company(['zip' => '1'])])->assertJsonValidationErrors(['customer.zip' => 'Il CAP ha 5 cifre.']);
        $this->assertNothingSaved();
    }

    public function test_the_checked_customer_can_be_sent_back_as_it_is()
    {
        foreach ([$this->company(['sdi_code' => '']), $this->person()] as $customer) {
            $checked = $this->postJson(route('till.customer'), $customer)->assertOk()->json('customer');
            $this->fill($this->one, $this->shoe);
            $this->sellWithInvoice($this->one, ['customer' => $checked])->assertOk();
        }
        $this->assertSame(['Mario Prova', 'Studio Esempio S.r.l.'], Invoice::query()->orderByDesc('id')->pluck('customer_name')->all());
    }

    public function test_the_pdf_is_a4_with_everything_and_never_changes()
    {
        $this->fill($this->one, $this->shoe, 2);
        $this->fill($this->one, $this->book);
        $this->sellWithInvoice($this->one, ['card_cents' => 10000])->assertOk();
        $invoice = Invoice::query()->sole();
        $page = $this->pages(File::get($this->printPath(PrintJob::query()->sole())))[0];

        $this->assertSame([210.0, 297.0], [$page['width'], $page['height']]);
        foreach ([
            'Negozio di Prova S.r.l.', '12345678903', 'negozio@esempio.it', 'FATTURA', '1/2027', '12/01/2027', 'Studio Esempio S.r.l.', 'Via delle Prove', 'ABC1234',
            'Alba Runner', 'Alba Guida', '89,90 €', '179,80 €', '14,90 €', '22%', '4%', '147,38 €', '32,42 €', '14,33 €', '0,57 €', '194,70 €',
            '161,71 €', '32,99 €', '94,70 €', '100,00 €', 'Pagato in contanti', 'Pagato con carta', $invoice->totals_data['sale']['code'], 'Copia di cortesia.', 'Pagina 1 di 1',
        ] as $text) {
            foreach (explode(' ', $text) as $word) {
                $this->assertPageSees($word, $page['content']);
            }
        }

        $before = $this->pdf($invoice);
        $this->fillCompany(['name' => 'Altro nome', 'notice' => 'Altra dicitura.']);
        $this->shoe->product->update(['name' => 'Cambiato']);
        app(PricingService::class)->setBasePrice($this->shoe->product, 100, $this->admin);
        $this->one->update(['name' => 'Altra cassa']);
        $this->assertSame($before, $this->pdf($invoice->refresh()));
    }

    public function test_many_articles_go_on_numbered_pages()
    {
        foreach (range(1, 45) as $number) {
            $product = Product::factory()->create(['name' => "Modello_{$number}_ ".str_repeat('lunghissimo ', 6), 'base_price_cents' => 1001]);
            $this->fill($this->one, Variant::factory()->for($product)->create());
        }
        $pages = $this->pages(app(PrintService::class)->invoicePdf($this->invoiceCart($this->one)));

        $this->assertGreaterThan(2, count($pages));
        foreach ($pages as $index => $page) {
            $this->assertPageSees('Pagina '.($index + 1).' di '.count($pages), $page['content']);
            $this->assertPageSees('cortesia.', $page['content']);
        }
        $all = implode('', array_column($pages, 'content'));
        foreach (range(1, 45) as $number) {
            $this->assertPageSees("Modello_{$number}_", $all);
        }
    }

    public function test_a_print_that_fails_leaves_the_invoice_and_is_repeated()
    {
        File::deleteDirectory($this->folder);
        $this->fill($this->one, $this->shoe);
        $response = $this->sellWithInvoice($this->one)->assertOk();
        $sale = Sale::query()->sole();
        $this->assertStringContainsString('non esiste o non si raggiunge', $response->json('invoice.print.problem'));
        $this->assertSame(PrintStatus::Failed, PrintJob::query()->sole()->status);

        File::makeDirectory($this->folder);
        $this->postJson(route('till.invoice.print', [$this->one, $sale]))->assertOk()->assertJsonPath('invoice.print.problem', null);
        $this->assertCount(1, $this->waitingFiles());
        $this->assertStringContainsString('già in attesa', $this->postJson(route('till.invoice.print', [$this->one, $sale]))->json('invoice.print.problem'));

        // Senza stampante la fattura vale lo stesso.
        $this->one->update(['invoice_printer_id' => null]);
        $this->fill($this->one, $this->shoe);
        $this->sellWithInvoice($this->one)->assertOk()->assertJsonPath('invoice.print.problem', 'Cassa 1 non ha una stampante per le fatture.');
        $this->assertDatabaseCount('invoices', 2);
    }

    public function test_a_receipt_sale_gets_its_invoice_only_on_the_same_day()
    {
        $this->fill($this->one, $this->shoe);
        $sale = $this->sellCart($this->one);
        $store = fn () => $this->post(route('sales.invoice.store', $sale), [...$this->person(), 'print_invoice' => true]);

        $this->get(route('sales.show', $sale))->assertInertia(fn (Assert $page) => $page->where('can_invoice', true)->where('invoice', null));
        $this->get(route('sales.invoice.create', $sale))->assertInertia(fn (Assert $page) => $page->component('sales/invoice')->where('sale.code', $sale->code));
        $this->post(route('sales.invoice.store', $sale), $this->person(['zip' => 'x']))->assertSessionHasErrors('zip');

        $store()->assertRedirect(route('sales.show', $sale));
        $store()->assertRedirect(route('sales.show', $sale));
        $this->assertSame('1/2027', Invoice::query()->sole()->label());
        $this->assertSame(1, PrintJob::query()->where('document_type', PrintedDocument::Invoice)->count());
        $this->get(route('sales.show', $sale))->assertInertia(fn (Assert $page) => $page->where('can_invoice', false)->where('invoice.label', '1/2027'));

        $this->fill($this->one, $this->shoe);
        $late = $this->sellCart($this->one);
        $this->travelTo('2027-01-13 00:00:01');
        $this->get(route('sales.show', $late))->assertInertia(fn (Assert $page) => $page->where('can_invoice', false));
        $this->get(route('sales.invoice.create', $late))->assertRedirect(route('sales.show', $late));
        $this->post(route('sales.invoice.store', $late), $this->person());
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_the_list_is_for_the_admin_and_finds_numbers_and_names()
    {
        foreach ([$this->company(), $this->person(), $this->company(['name' => '100% Sport_Uno'])] as $customer) {
            $this->fill($this->one, $this->shoe);
            $this->sellWithInvoice($this->one, ['customer' => $customer])->assertOk();
        }
        $this->get(route('invoices.index'))->assertForbidden();
        $this->get(route('invoices.show', Invoice::query()->firstOrFail()))->assertForbidden();

        $this->actingAs($this->admin);
        $labels = fn (string $search) => array_column($this->get(route('invoices.index', ['cerca' => $search]))->assertOk()->inertiaProps('invoices'), 'label');
        $this->assertSame(['3/2027', '2/2027', '1/2027'], $labels(''));
        $this->assertSame(['2/2027'], $labels('2'));
        $this->assertSame(['2/2027'], $labels('2/2027'));
        $this->assertSame([], $labels('2/2026'));
        $this->assertSame(['2/2027'], $labels('mario'));
        $this->assertSame(['3/2027'], $labels('100%'));
        $this->assertSame(['3/2027'], $labels('sport_'));
        $this->assertSame([], $labels('studio%srl'));

        $this->get(route('invoices.show', Invoice::query()->firstOrFail()))->assertInertia(fn (Assert $page) => $page
            ->component('invoices/show')->where('invoice.label', '1/2027')->where('invoice.vat.0.rate', 22)->where('invoice.print.status', 'in_attesa'));
        $this->get(route('prints.index'))->assertInertia(fn (Assert $page) => $page->where('jobs.0.document', 'fattura')->where('jobs.0.invoice', '3/2027')->where('jobs.0.pages', 1));
    }

    public function test_sellers_handle_only_their_own_invoices_and_never_see_costs()
    {
        $this->shoe->forceFill(['avg_cost' => '43.2100'])->save();
        $this->fill($this->one, $this->shoe);
        $response = $this->sellWithInvoice($this->one);
        $invoice = Invoice::query()->sole();
        $this->moveTo(PrintService::PRINTED, PrintJob::query()->sole());

        $page = $this->get(route('sales.show', $invoice->sale))->assertOk();
        $this->get(route('sales.index'))->assertInertia(fn (Assert $page) => $page->where('sales.0.invoice', '1/2027'));
        foreach ([(string) $response->getContent(), (string) json_encode($page->inertiaProps())] as $sent) {
            foreach (['43.21', 'cost', 'margin', 'supplier'] as $word) {
                $this->assertStringNotContainsString($word, $sent);
            }
        }
        $this->from(route('sales.show', $invoice->sale))->post(route('invoices.print', $invoice))->assertRedirect(route('sales.show', $invoice->sale));
        $this->assertDatabaseCount('print_jobs', 2);

        $this->actingAs(User::factory()->create());
        $this->get(route('sales.show', $invoice->sale))->assertForbidden();
        $this->post(route('invoices.print', $invoice))->assertForbidden();
        $this->post(route('invoices.email', $invoice), ['email' => 'x@esempio.it'])->assertForbidden();
        $this->postJson(route('till.invoice.print', [$this->one, $invoice->sale]))->assertForbidden();
        $this->postJson(route('till.invoice.email', [$this->one, $invoice->sale]), ['email' => 'x@esempio.it'])->assertForbidden();
        $this->get(route('sales.invoice.create', $invoice->sale))->assertForbidden();
        $this->post(route('sales.invoice.store', $invoice->sale), $this->person())->assertForbidden();
    }

    public function test_invoices_need_their_permission()
    {
        $role = Role::query()->forceCreate(['name' => 'solo-cassa', 'permissions' => ['sales.create']]);
        $this->fill($this->one, $this->shoe);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));

        $this->sellWithInvoice($this->one)->assertForbidden();
        $this->postJson(route('till.customer'), $this->company())->assertForbidden();
        $this->assertNothingSaved();
        $this->sell($this->one, $this->payment($this->one))->assertOk();
    }

    public function test_the_receipt_starts_with_the_company()
    {
        $this->fill($this->one, $this->shoe);
        $this->sellCart($this->one);
        $content = $this->pages(File::get($this->printPath(PrintJob::query()->sole())))[0]['content'];

        foreach (['Negozio di Prova S.r.l.', '20100 Milano (MI)', 'P. IVA 12345678903', 'Tel. 02 0000000'] as $text) {
            $this->assertPageSees($text, $content);
        }
        // Uguale alla partita IVA: scriverlo due volte non serve.
        $this->assertPageDoesntSee('C.F.', $content);
    }
}
