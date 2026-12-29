<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Services\PrintService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * La fattura o la nota di credito per il cliente, con lo stesso PDF che si stampa.
 */
class InvoiceMail extends Mailable
{
    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->invoice->title()} - {$this->invoice->company()->name}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.invoice', with: [
            'company' => $this->invoice->company(),
            'total' => $this->invoice->totals_data['total_cents'],
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn () => app(PrintService::class)->invoicePdf($this->invoice),
                str_replace([' ', '/'], '-', $this->invoice->title()).'.pdf',
            )->withMime('application/pdf'),
        ];
    }
}
