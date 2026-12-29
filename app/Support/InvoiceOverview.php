<?php

namespace App\Support;

use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\PrintJob;
use App\Services\PrintService;

/**
 * Le fatture come le vedono le pagine. Le leggono anche i venditori: niente
 * costi, margini e fornitori.
 */
class InvoiceOverview
{
    public function __construct(private PrintService $prints, private SaleOverview $sales) {}

    /**
     * Una riga dell'elenco. `emails` va già caricata.
     *
     * @return array<string, mixed>
     */
    public function summary(Invoice $invoice, ?PrintJob $print): array
    {
        return [
            'id' => $invoice->id,
            'label' => $invoice->label(),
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
        $invoice->load(['user', 'emails.user']);
        $print = $this->prints->lastInvoice($invoice);
        $this->prints->sync($print === null ? [] : [$print]);

        return [
            ...$this->summary($invoice, $print),
            'sale_id' => $invoice->sale_id,
            'register' => $invoice->totals_data['sale']['register'],
            'user' => $invoice->user->name,
            'customer_data' => $invoice->customer()->toArray(),
            'lines' => $invoice->lines_data,
            'vat' => $invoice->totals_data['vat'],
            'emails' => $invoice->emails->map(fn (EmailLog $email) => [
                'id' => $email->id,
                'recipient' => $email->recipient,
                'status' => $email->status->value,
                'error' => $email->error,
                'user' => $email->user->name,
                'created_at' => $email->created_at->toIso8601String(),
                'sent_at' => $email->sent_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
