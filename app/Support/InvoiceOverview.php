<?php

namespace App\Support;

use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\PrintJob;
use App\Services\PrintService;

/**
 * Le fatture e le note di credito come le vedono le pagine. Le leggono anche i venditori: niente
 * costi, margini e fornitori.
 */
class InvoiceOverview
{
    public function __construct(private PrintService $prints, private SaleOverview $sales) {}

    /**
     * Una riga dell'elenco. `emails` e `related` vanno già caricate.
     *
     * @return array<string, mixed>
     */
    public function summary(Invoice $invoice, ?PrintJob $print): array
    {
        return [
            'id' => $invoice->id,
            'type' => $invoice->type->value,
            'label' => $invoice->label(),
            // Solo per una nota di credito: la fattura che corregge.
            'related' => $invoice->related?->reference(),
            'issued_at' => $invoice->issued_at->toIso8601String(),
            'customer' => $invoice->customer_name,
            'sale_code' => $invoice->totals_data['sale']['code'],
            'total_cents' => $invoice->totals_data['total_cents'],
            'print' => $this->sales->receipt($print),
            'email_status' => $invoice->emails->first()?->status->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Invoice $invoice): array
    {
        $invoice->load(['user', 'emails.user', 'related', 'return', 'creditNotes']);
        $print = $this->prints->lastInvoice($invoice);
        $this->prints->sync($print === null ? [] : [$print]);

        return [
            ...$this->summary($invoice, $print),
            'sale_id' => $invoice->sale_id ?? $invoice->return?->sale_id,
            'return' => $invoice->return?->only(['id', 'code']),
            'credit_notes' => $invoice->creditNotes->map(fn (Invoice $note) => [
                ...$note->reference(),
                'issued_at' => $note->issued_at->toIso8601String(),
                'total_cents' => $note->totals_data['total_cents'],
            ])->all(),
            'register' => $invoice->totals_data['return']['register'] ?? $invoice->totals_data['sale']['register'],
            'user' => $invoice->user->name,
            'customer_data' => $invoice->customer()->toArray(),
            'email' => $invoice->customer()->email,
            'lines' => $invoice->lines_data,
            'vat' => $invoice->totals_data['vat'],
            'emails' => $invoice->emails->map(fn (EmailLog $email) => self::email($email))->all(),
        ];
    }

    /**
     * Un invio. `user` va già caricato.
     *
     * @return array<string, mixed>
     */
    public static function email(EmailLog $email): array
    {
        return [
            'id' => $email->id,
            'recipient' => $email->recipient,
            'status' => $email->status->value,
            'error' => $email->error,
            'user' => $email->user->name,
            'created_at' => $email->created_at->toIso8601String(),
            'sent_at' => $email->sent_at?->toIso8601String(),
        ];
    }
}
