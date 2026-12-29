<?php

namespace App\Services;

use App\Enums\EmailStatus;
use App\Exceptions\InvoiceRefused;
use App\Jobs\SendInvoiceEmail;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Mette in coda gli invii delle fatture. Chi chiama non aspetta il server email.
 */
class InvoiceMailService
{
    public function __construct(private ShopMailService $mail) {}

    /**
     * Una riga e un lavoro in coda, insieme: nessuno dei due resta senza l'altro.
     */
    public function send(Invoice $invoice, string $recipient, User $user): EmailLog
    {
        if (! $this->mail->isReady()) {
            throw new InvoiceRefused('La casella del negozio non è impostata: la imposta l\'amministratore in Impostazioni.');
        }

        return DB::transaction(function () use ($invoice, $recipient, $user): EmailLog {
            // Con la fattura bloccata, due invii insieme allo stesso indirizzo diventano uno.
            Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            $waiting = EmailLog::query()
                ->where(['invoice_id' => $invoice->id, 'recipient' => $recipient, 'status' => EmailStatus::Pending])
                ->lockForUpdate()
                ->exists();

            if ($waiting) {
                throw new InvoiceRefused("L'email per {$recipient} è già in attesa: parte da sola.");
            }

            $log = (new EmailLog)->forceFill([
                'invoice_id' => $invoice->id,
                'recipient' => $recipient,
                'status' => EmailStatus::Pending,
                'user_id' => $user->id,
            ]);
            $log->save();
            SendInvoiceEmail::dispatch($log->id);

            return $log;
        });
    }
}
