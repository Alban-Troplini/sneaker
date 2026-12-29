<?php

namespace App\Services;

use App\Enums\InvoiceType;
use App\Exceptions\InvoiceRefused;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\User;
use App\Support\InvoiceCustomer;
use App\Support\ShopSettings;
use App\Support\VatSummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Unico punto che scrive fatture e numerazione.
 *
 * La riga di `document_sequences` si blocca per ultima, dopo tutti gli altri
 * blocchi: chi emette aspetta il meno possibile e nessuno si blocca a vicenda.
 * Se la transazione si annulla, torna indietro anche il numero.
 */
class InvoiceService
{
    private const ATTEMPTS = 3;

    public function __construct(private ShopSettings $settings) {}

    /**
     * La fattura di una vendita già chiusa con la ricevuta, solo nello stesso
     * giorno: così la data della fattura è quella della vendita. Se c'è già, dà
     * quella, con `wasRecentlyCreated` falso.
     */
    public function issueLater(Sale $sale, InvoiceCustomer $customer, User $user): Invoice
    {
        return DB::transaction(function () use ($sale, $customer, $user): Invoice {
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $done = Invoice::query()->where('type', InvoiceType::Invoice)->where('sale_id', $sale->id)->lockForUpdate()->first();

            if ($done !== null) {
                return $done;
            }

            if (! $sale->sold_at->isToday()) {
                throw new InvoiceRefused('La fattura si può fare solo nello stesso giorno della vendita.');
            }

            return $this->issue($sale, $customer, $user);
        }, self::ATTEMPTS);
    }

    /**
     * Emette la fattura dentro la transazione di chi chiama, che ha già salvato
     * vendita, righe e pagamenti.
     */
    public function issue(Sale $sale, InvoiceCustomer $customer, User $user): Invoice
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Una fattura si emette solo dentro una transazione.');
        }

        $company = $this->settings->company();

        if ($company->missing() !== []) {
            throw new InvoiceRefused('La fattura non si può emettere. Nei dati dell\'azienda manca: '.implode(', ', $company->missing()).'. Li scrive l\'amministratore in Impostazioni.');
        }

        // Riletti tutti: chi chiama può avere in mano la vendita appena creata.
        $sale->load(['session.register', 'payments', 'lines.variant.size', 'lines.variant.product.brand']);
        $lines = $this->lines($sale);
        $vat = VatSummary::of($lines);

        if (array_sum(array_column($vat, 'total_cents')) !== $sale->total_cents) {
            throw new LogicException("Le righe della vendita {$sale->code} non sommano al totale.");
        }

        [$year, $number, $issuedAt] = $this->next(InvoiceType::Invoice);

        $invoice = (new Invoice)->forceFill([
            'type' => InvoiceType::Invoice,
            'year' => $year,
            'number' => $number,
            'issued_at' => $issuedAt,
            'sale_id' => $sale->id,
            'customer_name' => $customer->fullName(),
            'company_data' => $company->toArray(),
            'customer_data' => $customer->toArray(),
            'lines_data' => $lines,
            'totals_data' => [
                'total_cents' => $sale->total_cents,
                'vat' => $vat,
                'payments' => $sale->payments->map(fn (Payment $payment) => [
                    'method' => $payment->method->value,
                    'amount_cents' => $payment->amount_cents,
                ])->values()->all(),
                'sale' => [
                    'code' => $sale->code,
                    'sold_at' => $sale->sold_at->format('Y-m-d H:i:s'),
                    'register' => $sale->session->register->name,
                ],
            ],
            'user_id' => $user->id,
        ]);
        $invoice->save();

        return $invoice;
    }

    /**
     * Il prossimo numero dell'anno. La riga si crea o si aumenta con una sola
     * istruzione, che la blocca fino alla fine della transazione: leggerla prima
     * e scriverla poi farebbe bloccare a vicenda le prime due fatture dell'anno.
     *
     * @return array{int, int, CarbonImmutable} anno, numero e momento dell'emissione
     */
    private function next(InvoiceType $type): array
    {
        $asked = now()->toImmutable();
        $key = ['type' => $type->value, 'year' => $asked->year];

        DB::table('document_sequences')->upsert(
            [[...$key, 'last_number' => 1, 'created_at' => $asked, 'updated_at' => $asked]],
            ['type', 'year'],
            ['last_number' => DB::raw('document_sequences.last_number + 1'), 'updated_at' => $asked],
        );

        $number = (int) DB::table('document_sequences')->where($key)->lockForUpdate()->value('last_number');

        // L'ora si legge dopo la fila, così segue l'ordine dei numeri. Chi ha
        // aspettato oltre la mezzanotte di Capodanno resta nell'anno in cui ha chiesto.
        $now = now()->toImmutable();

        return [$asked->year, $number, $now->year === $asked->year ? $now : $asked];
    }

    /**
     * Niente costi: una fattura la leggono venditori e clienti.
     *
     * @return list<array{code: string, name: string, brand: string, color: string, size: string, qty: int, unit_price_cents: int, total_cents: int, vat_rate: int}>
     */
    private function lines(Sale $sale): array
    {
        return array_values($sale->lines->sortBy('id')->map(fn (SaleLine $line) => [
            'code' => $line->variant->qr_code,
            ...$line->variant->label(),
            'qty' => $line->qty,
            'unit_price_cents' => $line->unit_price_cents,
            'total_cents' => $line->qty * $line->unit_price_cents,
            'vat_rate' => $line->vat_rate,
        ])->all());
    }
}
