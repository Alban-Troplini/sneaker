<?php

namespace Tests\Concerns;

use App\Models\Invoice;
use App\Models\Register;
use App\Support\ShopSettings;
use Illuminate\Testing\TestResponse;

/**
 * Le fatture nei test. Va usato insieme a UsesTill.
 */
trait IssuesInvoices
{
    /** @param  array<string, string|null>  $changes */
    protected function fillCompany(array $changes = []): void
    {
        app(ShopSettings::class)->setCompany([
            'name' => 'Negozio di Prova S.r.l.', 'address' => 'Via dell\'Esempio 1', 'zip' => '20100', 'city' => 'Milano', 'province' => 'MI',
            'vat_number' => '12345678903', 'tax_code' => '12345678903', 'phone' => '02 0000000', 'email' => 'negozio@esempio.it',
            'notice' => 'Copia di cortesia.', ...$changes,
        ]);
    }

    /** Una casella che non esiste: nei test le email non escono. */
    protected function fillMailbox(int $port = 2525): void
    {
        app(ShopSettings::class)->setMailbox(
            ['host' => '127.0.0.1', 'port' => $port, 'encryption' => 'nessuna', 'username' => null, 'from' => 'negozio@esempio.it'],
            null,
        );
    }

    /**
     * @param  array<string, string|null>  $changes
     * @return array<string, string|null>
     */
    protected function company(array $changes = []): array
    {
        return [
            'kind' => 'azienda', 'name' => 'Studio Esempio S.r.l.', 'vat_number' => '12345678903', 'address' => 'Via delle Prove 12',
            'zip' => '20100', 'city' => 'Milano', 'province' => 'MI', 'sdi_code' => 'ABC1234', 'email' => 'cliente@esempio.it', ...$changes,
        ];
    }

    /**
     * @param  array<string, string|null>  $changes
     * @return array<string, string|null>
     */
    protected function person(array $changes = []): array
    {
        return [
            'kind' => 'privato', 'first_name' => 'Mario', 'last_name' => 'Prova', 'tax_code' => 'RSSMRA85T10A562S',
            'address' => 'Via delle Prove 3', 'zip' => '56017', 'city' => 'San Giuliano Terme', 'province' => 'PI', ...$changes,
        ];
    }

    /**
     * Incassa il carrello con la fattura, come fa la pagina.
     *
     * @param  array<string, mixed>  $changes
     */
    protected function sellWithInvoice(Register $register, array $changes = []): TestResponse
    {
        return $this->sell($register, $this->payment($register, ['customer' => $this->company(), 'print_invoice' => true, ...$changes]));
    }

    protected function invoiceCart(Register $register): Invoice
    {
        return Invoice::query()->findOrFail($this->sellWithInvoice($register)->assertOk()->json('invoice.id'));
    }
}
