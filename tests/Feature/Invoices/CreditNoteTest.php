<?php

namespace Tests\Feature\Invoices;

use App\Enums\InvoiceType;
use App\Enums\LocationType;
use App\Mail\InvoiceMail;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Register;
use App\Models\User;
use App\Models\Variant;
use App\Services\InvoiceService;
use App\Services\PrintService;
use App\Support\InvoiceFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Concerns\ChecksStock;
use Tests\Concerns\IssuesInvoices;
use Tests\Concerns\MakesReturns;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class CreditNoteTest extends TestCase
{
    use ChecksStock, IssuesInvoices, MakesReturns, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $seller;

    private User $admin;

    private Register $one;

    private Variant $shoe;

    private Variant $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 10:00:00');
        $this->seller = User::factory()->create(['name' => 'Giulia']);
        $this->admin = User::factory()->admin()->create();
        $this->one = Register::query()->orderBy('id')->firstOrFail();
        // Un prezzo che, arrotondato pezzo per pezzo, non darebbe l'IVA della fattura.
        $this->shoe = Variant::factory()->for(Product::factory()->create(['name' => 'Runner', 'base_price_cents' => 1494]))->create();
        $this->book = Variant::factory()->for(Product::factory()->create(['name' => 'Guida', 'base_price_cents' => 1490, 'vat_rate' => 4]))->create();
        $shop = Location::ofType(LocationType::Shop);
        $this->addStock($this->shoe, $shop, 50);
        $this->addStock($this->book, $shop, 50);
        $this->openTill($this->one, $this->seller);
        $this->actingAs($this->seller);
        $this->fillCompany();
        $this->fillMailbox();
        Queue::fake();
    }

    private function invoiced(int $shoes = 3, int $books = 2): Invoice
    {
        $this->fill($this->one, $this->shoe, $shoes);
        $this->fill($this->one, $this->book, $books);

        return $this->invoiceCart($this->one);
    }

    public function test_partial_returns_make_linked_notes_that_add_up_to_the_invoice()
    {
        $invoice = $this->invoiced();
        $sale = $invoice->sale;
        // Azienda e articoli cambiano, la nota segue la fattura.
        $this->fillCompany(['name' => 'Nome Nuovo S.r.l.']);
        $this->shoe->product->update(['name' => 'Runner Nuova']);

        $returns = [
            $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)]),
            $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe), $this->piece($sale, $this->book, 1, 'difetto', 'difettoso')]),
            $this->giveBack($this->one, $sale, [$this->piece($sale, $this->book), $this->piece($sale, $this->shoe)]),
        ];

        $notes = $invoice->creditNotes;
        $this->assertSame(['1/2027', '2/2027', '3/2027'], $notes->map->label()->all());
        $this->assertSame(array_column($returns, 'id'), $notes->pluck('return_id')->all());
        $sums = [];
        foreach ($notes as $note) {
            $this->assertSame(InvoiceType::CreditNote, $note->type);
            $this->assertNull($note->sale_id);
            $this->assertEquals([$invoice->company_data, $invoice->customer_data, $invoice->customer_name], [$note->company_data, $note->customer_data, $note->customer_name]);
            $this->assertSame($invoice->label(), $note->totals_data['invoice']['label']);
            foreach ($note->totals_data['vat'] as $row) {
                foreach (['taxable_cents', 'vat_cents', 'total_cents'] as $field) {
                    $sums[$row['rate']][$field] = ($sums[$row['rate']][$field] ?? 0) + $row[$field];
                }
            }
        }
        foreach ($invoice->totals_data['vat'] as $row) {
            $this->assertSame([$row['taxable_cents'], $row['vat_cents'], $row['total_cents']], [$sums[$row['rate']]['taxable_cents'], $sums[$row['rate']]['vat_cents'], $sums[$row['rate']]['total_cents']]);
        }
        $this->assertSame('Runner', $notes[0]->lines_data[0]['name']);
        // Le fatture vanno avanti per conto loro.
        $this->assertSame('2/2027', $this->invoiced()->label());
    }

    public function test_a_sale_without_an_invoice_makes_no_note_and_cannot_be_invoiced_any_more()
    {
        $this->fill($this->one, $this->shoe, 2);
        $sale = $this->sellCart($this->one);
        $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)]);

        $this->assertDatabaseCount('invoices', 0);
        $this->get(route('sales.show', $sale))->assertInertia(fn (Assert $page) => $page->where('can_invoice', false));
        $this->get(route('sales.invoice.create', $sale))->assertRedirect(route('sales.show', $sale));
        $this->post(route('sales.invoice.store', $sale), $this->person())->assertRedirect();
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('document_sequences', 0);
    }

    public function test_the_new_sale_of_an_exchange_can_have_its_own_invoice()
    {
        $sale = $this->invoiced()->sale;
        $return = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)], [$this->shoe->id => 1]);
        $this->assertSame([['method' => 'cambio', 'amount_cents' => 1494]], $return->creditNote->totals_data['payments']);

        $new = app(InvoiceService::class)->issueLater($return->exchangeSale, InvoiceFields::customer($this->company()), $this->seller);

        $this->assertSame('2/2027', $new->label());
        $this->assertSame([['method' => 'cambio', 'amount_cents' => 1494]], $new->totals_data['payments']);
        $this->assertStringContainsString('%PDF', app(PrintService::class)->invoicePdf($new));
    }

    public function test_an_error_leaves_no_return_and_no_missing_number()
    {
        $invoice = $this->invoiced();
        $sale = $invoice->sale;
        $draft = $this->draft($sale, [$this->piece($sale, $this->shoe)], [$this->book->id => 1]);
        Invoice::created(fn () => throw new RuntimeException('Guasto di prova'));

        $this->send($this->one, $draft)->assertServerError();

        Invoice::flushEventListeners();
        $this->assertDatabaseCount('returns', 0);
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame(0, DB::table('document_sequences')->where('type', 'nota_di_credito')->count());
        $this->assertStockMatchesMovements();
        $this->send($this->one, $draft)->assertOk();
        $this->send($this->one, $draft)->assertOk();
        $this->assertSame(['1/2027'], $invoice->creditNotes()->get()->map->label()->all());
    }

    public function test_the_note_is_printed_and_sent_when_asked()
    {
        $invoice = $this->invoiced();
        $sale = $invoice->sale;
        $jobs = fn () => PrintJob::query()->where('document_type', 'fattura')->where('document_id', '!=', $invoice->id)->count();

        $quiet = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->shoe)]);
        $this->assertSame(0, $jobs());
        $this->assertDatabaseCount('email_logs', 0);

        $note = $this->giveBack($this->one, $sale, [$this->piece($sale, $this->book)], changes: ['print_note' => true, 'email_note' => true])->creditNote;
        $this->assertSame(1, $jobs());
        $this->assertDatabaseHas('email_logs', ['invoice_id' => $note->id, 'recipient' => 'cliente@esempio.it']);

        // Dopo, dalla pagina del reso.
        $this->from(route('returns.show', $quiet))->post(route('invoices.print', $quiet->creditNote))->assertRedirect(route('returns.show', $quiet));
        $this->post(route('invoices.email', $quiet->creditNote), ['email' => 'altro@esempio.it'])->assertRedirect();
        $this->assertDatabaseCount('email_logs', 2);

        $mail = new InvoiceMail($note);
        $mail->assertHasSubject('Nota di credito 2/2027 - Negozio di Prova S.r.l.');
        $mail->assertSeeInText('relativa alla fattura 1/2027');
        $this->assertSame('Nota-di-credito-2-2027.pdf', $mail->attachments()[0]->as);
        $page = implode("\n", array_column($this->pages(app(PrintService::class)->invoicePdf($note)), 'content'));
        foreach (['NOTA DI CREDITO', 'Relativa alla fattura n. 1/2027', 'Totale a credito', 'Rimborsato in contanti', "Reso {$note->return->code}", 'Studio Esempio S.r.l.', '14,90 €'] as $text) {
            $this->assertPageSees($text, $page);
        }
    }

    public function test_the_admin_finds_notes_among_the_invoices()
    {
        $invoice = $this->invoiced();
        $this->travel(1)->minutes();
        $return = $this->giveBack($this->one, $invoice->sale, [$this->piece($invoice->sale, $this->shoe)]);
        $note = $return->creditNote;

        $this->actingAs($this->admin);
        $this->get(route('invoices.index'))->assertInertia(fn (Assert $page) => $page
            ->has('invoices', 2)
            ->where('invoices.0.type', 'nota_di_credito')->where('invoices.0.label', '1/2027')->where('invoices.0.related', ['id' => $invoice->id, 'label' => '1/2027'])
            ->where('invoices.1.type', 'fattura')->where('invoices.1.related', null));
        $this->get(route('invoices.show', $note))->assertInertia(fn (Assert $page) => $page
            ->where('invoice.return.code', $return->code)->where('invoice.sale_id', $invoice->sale_id)->where('invoice.credit_notes', []));
        $this->get(route('invoices.show', $invoice))->assertInertia(fn (Assert $page) => $page
            ->where('invoice.credit_notes.0.id', $note->id)->where('invoice.credit_notes.0.total_cents', 1494));
    }
}
