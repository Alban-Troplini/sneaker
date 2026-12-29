<?php

namespace Tests\Feature\Invoices;

use App\Enums\EmailStatus;
use App\Jobs\SendInvoiceEmail;
use App\Mail\InvoiceMail;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Register;
use App\Models\User;
use App\Models\Variant;
use App\Services\ShopMailService;
use App\Support\ShopSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Concerns\IssuesInvoices;
use Tests\Concerns\UsesPrintFolder;
use Tests\Concerns\UsesTill;
use Tests\TestCase;

class InvoiceEmailTest extends TestCase
{
    use IssuesInvoices, RefreshDatabase, UsesPrintFolder, UsesTill;

    private User $seller;

    private Register $one;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
        $this->seller = User::factory()->create();
        $this->actingAs($this->seller);
        $this->one = Register::query()->orderBy('id')->firstOrFail();
        $this->openTill($this->one, $this->seller);
        $this->fillCompany();
        $this->fillMailbox();
        $this->fill($this->one, Variant::factory()->for(Product::factory()->create(['base_price_cents' => 8990]))->create());
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['--once' => true, '--sleep' => 0]);
    }

    public function test_the_email_waits_in_the_queue_and_the_till_does_not()
    {
        $this->sellWithInvoice($this->one, ['email_invoice' => true, 'print_invoice' => false])->assertOk()
            ->assertJsonPath('invoice.sending', ['recipient' => 'cliente@esempio.it', 'status' => 'in_attesa', 'problem' => null]);
        $log = EmailLog::query()->sole();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame([$this->seller->id, EmailStatus::Pending], [$log->user_id, $log->status]);

        // Nessun server risponde su quella porta: resta in attesa, con il motivo, e il lavoro torna in coda.
        $this->work();
        $log->refresh();
        $this->assertSame(EmailStatus::Pending, $log->status);
        $this->assertStringContainsString('non si raggiunge', (string) $log->error);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->work();
        $this->assertSame(1, (int) DB::table('jobs')->value('attempts'));

        // Dopo troppi giorni ci si ferma, e lo si dice.
        $this->travel(SendInvoiceEmail::KEEP_TRYING_DAYS + 1)->days();
        $this->work();
        $this->assertSame(EmailStatus::Failed, $log->refresh()->status);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_the_same_recipient_does_not_wait_twice()
    {
        $invoice = $this->invoiceCart($this->one);
        $send = fn (string $email) => $this->postJson(route('till.invoice.email', [$this->one, $invoice->sale]), ['email' => $email]);

        $send('Altro@Esempio.it')->assertOk()->assertJsonPath('invoice.sending.recipient', 'altro@esempio.it')->assertJsonPath('invoice.sending.problem', null);
        $this->assertStringContainsString('già in attesa', $send('altro@esempio.it')->json('invoice.sending.problem'));
        $send('cliente@esempio.it')->assertJsonPath('invoice.sending.problem', null);
        $send('sbagliata')->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('email_logs', 2);
        $this->assertDatabaseCount('jobs', 2);
        $this->assertSame('cliente@esempio.it', $invoice->refresh()->customer()->email);

        EmailLog::query()->update(['status' => EmailStatus::Sent]);
        $send('altro@esempio.it')->assertJsonPath('invoice.sending.problem', null);
        $this->assertDatabaseCount('email_logs', 3);
    }

    public function test_without_a_mailbox_the_invoice_is_issued_and_the_problem_is_said()
    {
        DB::table('settings')->where('key', 'like', 'mail%')->delete();
        $this->get(route('till.show'))->assertInertia(fn (Assert $page) => $page->where('invoicing.mail_ready', false));

        $response = $this->sellWithInvoice($this->one, ['email_invoice' => true])->assertOk();

        $this->assertStringContainsString('casella del negozio non è impostata', $response->json('invoice.sending.problem'));
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('email_logs', 0);
    }

    public function test_the_message_has_the_pdf_and_the_shop_name()
    {
        $invoice = $this->invoiceCart($this->one);
        $mail = new InvoiceMail($invoice);

        $mail->assertHasSubject("Fattura {$invoice->label()} - Negozio di Prova S.r.l.");
        $mail->assertSeeInHtml('89,90 €');
        $mail->assertSeeInText('Copia di cortesia.');
        // L'indirizzo dell'app vale solo in negozio: al cliente non serve.
        $mail->assertDontSeeInHtml(config()->string('app.url'));
        [$file] = $mail->attachments();
        $this->assertSame("Fattura-1-{$invoice->year}.pdf", $file->as);
        $this->assertStringStartsWith('%PDF', $file->attachWith(fn () => '', fn ($data) => $data()));
    }

    /** @return array<string, array{TransportException, bool, string}> */
    public static function failures(): array
    {
        return [
            'rete assente' => [new TransportException('Connection could not be established with host "x:587"'), true, 'non si raggiunge'],
            'server occupato' => [new TransportException('Expected response code "250" but got code "451", with message "451 try later".', 451), true, '451 try later'],
            'indirizzo rifiutato' => [new TransportException('Expected response code "250" but got code "550", with message "550 no such user".', 550), false, '550 no such user'],
            'password sbagliata' => [new TransportException('Failed to authenticate on SMTP server with username "x"', 535), false, 'nome utente o password'],
            'certificato' => [new TransportException('certificate verify failed'), false, 'certificato'],
            'niente TLS' => [new TransportException('TLS required but neither TLS or STARTTLS are in use.'), false, 'protezione'],
        ];
    }

    #[DataProvider('failures')]
    public function test_every_failure_is_explained(TransportException $exception, bool $temporary, string $reason)
    {
        $mail = app(ShopMailService::class);

        $this->assertSame($temporary, $mail->isTemporary($exception));
        $this->assertStringContainsString($reason, $mail->explain($exception));
    }

    public function test_the_list_warns_about_emails_that_wait_too_long()
    {
        $this->sellWithInvoice($this->one, ['email_invoice' => true])->assertOk();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('invoices.index'))->assertInertia(fn (Assert $page) => $page->where('late_emails', 0)->where('invoices.0.email_status', 'in_attesa'));
        $this->travel(EmailLog::LATE_MINUTES)->minutes();
        $this->get(route('invoices.index'))->assertInertia(fn (Assert $page) => $page->where('late_emails', 1));
        $this->get(route('invoices.show', Invoice::query()->sole()))->assertInertia(fn (Assert $page) => $page->where('invoice.emails.0.recipient', 'cliente@esempio.it'));
    }

    public function test_the_password_is_encrypted_and_never_goes_back()
    {
        $this->actingAs(User::factory()->admin()->create());
        $data = ['host' => 'smtp.esempio.it', 'port' => '587', 'encryption' => 'starttls', 'username' => 'negozio@esempio.it', 'password' => ' segreta 1 ', 'from' => 'negozio@esempio.it'];
        $save = fn (array $changes = []) => $this->from(route('shop-settings.edit'))->put(route('shop-settings.mailbox'), [...$data, ...$changes]);

        $save(['password' => ''])->assertSessionHasErrors(['password' => 'Scrivi la password della casella.']);
        $save()->assertSessionHasNoErrors();
        $stored = DB::table('settings')->where('key', 'mail_password')->value('value');
        $this->assertStringNotContainsString('segreta', $stored);
        $this->assertSame(' segreta 1 ', Crypt::decryptString($stored));
        $page = $this->get(route('shop-settings.edit'))->assertInertia(fn (Assert $page) => $page->where('mailbox.has_password', true)->missing('mailbox.password'));
        $this->assertStringNotContainsString('segreta', (string) $page->getContent());
        $this->assertStringNotContainsString($stored, (string) $page->getContent());

        // Vuota resta quella di prima, ma non va verso un altro server.
        $save(['password' => '', 'from' => 'altra@esempio.it'])->assertSessionHasNoErrors();
        $this->assertSame(' segreta 1 ', app(ShopSettings::class)->mailbox()->password);
        $save(['password' => '', 'host' => 'smtp.altro.it'])->assertSessionHasErrors('password');
        $save(['password' => '', 'encryption' => 'nessuna'])->assertSessionHasErrors('password');
        $save(['host' => 'https://x', 'port' => '0', 'from' => 'x'])->assertSessionHasErrors(['host', 'port', 'from']);
        $save(['username' => '', 'password' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('settings', ['key' => 'mail_password', 'value' => null]);
    }

    public function test_the_test_email_says_what_is_wrong()
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('shop-settings.mailbox.test'), ['email' => 'prova@esempio.it'])
            ->assertSessionHasErrors(['email' => 'Il server email non si raggiunge: controlla la connessione a internet.']);
    }

    public function test_the_company_is_checked_and_saved_even_unfinished()
    {
        $this->actingAs(User::factory()->admin()->create());
        $save = fn (array $data) => $this->put(route('shop-settings.company'), ['address' => '', 'zip' => '', 'city' => '', 'province' => '', 'tax_code' => '', 'notice' => 'Copia.', ...$data]);

        $save(['name' => 'Prova', 'vat_number' => '123', 'province' => 'ZZ', 'rea' => '12', 'tax_regime' => 'RF19'])->assertSessionHasErrors(['vat_number', 'province', 'rea', 'tax_regime']);
        $save(['name' => 'Prova', 'vat_number' => 'IT12345678903', 'notice' => ''])->assertSessionHasErrors('notice');
        $save(['name' => 'Prova', 'vat_number' => 'IT12345678903'])->assertSessionHasNoErrors();

        $this->get(route('shop-settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('company.vat_number', '12345678903')
            ->where('missing', ['indirizzo', 'CAP', 'comune', 'provincia', 'codice fiscale']));

        $this->actingAs($this->seller);
        $save(['name' => 'Altro'])->assertForbidden();
        $this->put(route('shop-settings.mailbox'), [])->assertForbidden();
        $this->post(route('shop-settings.mailbox.test'), [])->assertForbidden();
    }

    public function test_the_password_reset_leaves_from_the_shop_mailbox()
    {
        Notification::fake();
        $this->post(route('logout'));

        $this->post(route('password.email'), ['email' => $this->seller->email])->assertSessionHasNoErrors();

        Notification::assertSentTo($this->seller, ResetPassword::class);
        $this->assertSame('shop', config('mail.default'));
        $this->assertSame('negozio@esempio.it', config('mail.mailers.shop.from.address'));
    }

    public function test_a_password_reset_that_does_not_leave_is_explained()
    {
        $this->post(route('logout'));

        $this->post(route('password.email'), ['email' => $this->seller->email])->assertSessionHasErrors('email');

        $this->assertStringContainsString('non si raggiunge', session('errors')->first('email'));
    }

    public function test_the_job_and_its_row_are_born_together()
    {
        $invoice = $this->invoiceCart($this->one);
        Queue::shouldReceive('connection')->andThrow(new \RuntimeException('Coda guasta'));

        $response = $this->postJson(route('till.invoice.email', [$this->one, $invoice->sale]), ['email' => 'x@esempio.it'])->assertOk();

        $this->assertStringContainsString('errore dell\'app', $response->json('invoice.sending.problem'));
        $this->assertDatabaseCount('email_logs', 0);
    }
}
