<?php

namespace App\Services;

use App\Enums\InvoiceType;
use App\Exceptions\InvoiceRefused;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ReturnLine;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SaleReturn;
use App\Models\User;
use App\Support\InvoiceCustomer;
use App\Support\ShopSettings;
use App\Support\VatSummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Unico punto che scrive fatture, note di credito e numerazione.
 *
 * La riga di `document_sequences` si blocca per ultima, dopo tutti gli altri
 * blocchi: chi emette aspetta il meno possibile e nessuno si blocca a vicenda.
 * Se la transazione si annulla, torna indietro anche il numero.
 */
class InvoiceService
{
    private const ATTEMPTS = 3;

    /** Al posto del metodo di pagamento, per la parte di un cambio che non è denaro. */
    public const EXCHANGED = 'cambio';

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

            // Con la vendita bloccata, un reso è già tutto qui o deve ancora cominciare.
            if ($sale->returns()->exists()) {
                throw new InvoiceRefused('Questa vendita ha un reso: non si può più fatturare.');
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
        $sale->load(['session.register', 'payments', 'lines.variant.size', 'lines.variant.product.brand', 'lines.promotion']);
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
                'payments' => $this->payments($sale->payments),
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
     * La nota di credito di un reso, dentro la transazione di ReturnService: la
     * vendita è bloccata, quindi le note già fatte sono tutte visibili. Azienda,
     * cliente e nomi degli articoli sono quelli della fattura.
     */
    public function credit(SaleReturn $return, Invoice $invoice, User $user): Invoice
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Una nota di credito si emette solo dentro una transazione.');
        }

        $return->load(['payments', 'lines.saleLine.variant', 'session.register']);
        $lines = $this->creditLines($return, $invoice);
        $credited = [];

        foreach ($invoice->creditNotes()->get() as $note) {
            foreach ($note->totals_data['vat'] as $row) {
                $credited[] = ['vat_rate' => $row['rate'], 'total_cents' => $row['total_cents']];
            }
        }

        $vat = VatSummary::credit($credited, $lines);

        if (array_sum(array_column($vat, 'total_cents')) !== $return->total_cents) {
            throw new LogicException("Le righe del reso {$return->code} non sommano al totale.");
        }

        [$year, $number, $issuedAt] = $this->next(InvoiceType::CreditNote);

        $note = (new Invoice)->forceFill([
            'type' => InvoiceType::CreditNote,
            'year' => $year,
            'number' => $number,
            'issued_at' => $issuedAt,
            'return_id' => $return->id,
            'related_invoice_id' => $invoice->id,
            'customer_name' => $invoice->customer_name,
            'company_data' => $invoice->company_data,
            'customer_data' => $invoice->customer_data,
            'lines_data' => $lines,
            'totals_data' => [
                'total_cents' => $return->total_cents,
                'vat' => $vat,
                'payments' => $this->payments($return->payments),
                'sale' => $invoice->totals_data['sale'],
                'return' => [
                    'code' => $return->code,
                    'returned_at' => $return->returned_at->format('Y-m-d H:i:s'),
                    'register' => $return->session->register->name,
                ],
                'invoice' => [
                    'label' => $invoice->label(),
                    'issued_at' => $invoice->issued_at->format('Y-m-d H:i:s'),
                ],
            ],
            'user_id' => $user->id,
        ]);
        $note->save();

        return $note;
    }

    /**
     * Gli importi sempre positivi. La parte coperta da un cambio non è denaro e
     * sta in una riga sua.
     *
     * @param  Collection<int, Payment>  $payments
     * @return list<array{method: string, amount_cents: int}>
     */
    private function payments(Collection $payments): array
    {
        $totals = [];

        foreach ($payments->sortBy('id') as $payment) {
            $method = $payment->exchanged ? self::EXCHANGED : $payment->method->value;
            $totals[$method] = ($totals[$method] ?? 0) + abs($payment->amount_cents);
        }

        return array_map(fn (string $method, int $cents) => ['method' => $method, 'amount_cents' => $cents], array_keys($totals), $totals);
    }

    /**
     * Le righe della fattura con i soli pezzi resi.
     *
     * @return list<array{code: string, name: string, brand: string, color: string, size: string, qty: int, unit_price_cents: int, total_cents: int, vat_rate: int, list_price_cents?: int, promotion?: string}>
     */
    private function creditLines(SaleReturn $return, Invoice $invoice): array
    {
        $returned = $return->lines->groupBy(fn (ReturnLine $line) => $line->saleLine->variant->qr_code);
        $lines = [];

        foreach ($invoice->lines_data as $line) {
            $qty = (int) $returned->get($line['code'])?->sum('qty');

            if ($qty > 0) {
                $lines[] = [...$line, 'qty' => $qty, 'total_cents' => $qty * $line['unit_price_cents']];
            }
        }

        return $lines;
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
     * Niente costi: una fattura la leggono venditori e clienti. Il prezzo è quello
     * pagato, da cui nasce l'IVA; prezzo pieno e promozione sono una nota, solo
     * per gli articoli scontati.
     *
     * @return list<array{code: string, name: string, brand: string, color: string, size: string, qty: int, unit_price_cents: int, total_cents: int, vat_rate: int, list_price_cents?: int, promotion?: string}>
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
            ...($line->promotion === null ? [] : [
                'list_price_cents' => $line->list_price_cents,
                'promotion' => $line->promotion->name,
            ]),
        ])->all());
    }
}
