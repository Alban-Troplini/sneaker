<?php

namespace App\Jobs;

use App\Enums\EmailStatus;
use App\Mail\InvoiceMail;
use App\Models\EmailLog;
use App\Services\ShopMailService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Manda una fattura per email. Se il server non si raggiunge l'email resta in
 * attesa e si riprova ogni minuto; se rifiuta, l'invio va in errore.
 */
class SendInvoiceEmail implements ShouldQueue
{
    use Queueable;

    private const RETRY_SECONDS = 60;

    /** Dopo questi giorni senza riuscirci, ci si ferma. */
    public const KEEP_TRYING_DAYS = 7;

    /** Meno di `retry_after` della coda: altrimenti un invio lento partirebbe due volte. */
    public int $timeout = 240;

    public function __construct(public int $logId) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDays(self::KEEP_TRYING_DAYS);
    }

    public function handle(ShopMailService $mail): void
    {
        $log = EmailLog::query()->with('invoice')->findOrFail($this->logId);

        if ($log->status !== EmailStatus::Pending) {
            return;
        }

        if (! $mail->isReady()) {
            $this->close($log, EmailStatus::Failed, 'La casella del negozio non è impostata: la imposta l\'amministratore in Impostazioni.');

            return;
        }

        try {
            $mail->use()->to($log->recipient)->send(new InvoiceMail($log->invoice));
        } catch (Throwable $exception) {
            if ($mail->isTemporary($exception)) {
                $this->close($log, EmailStatus::Pending, $mail->explain($exception).' Riprova da sola.');
                $this->release(self::RETRY_SECONDS);

                return;
            }

            if (! $exception instanceof TransportExceptionInterface) {
                report($exception);
            }

            $this->close($log, EmailStatus::Failed, $mail->explain($exception));

            return;
        }

        $this->close($log, EmailStatus::Sent);
    }

    /**
     * Solo se la coda rinuncia: troppi giorni di attesa o un guasto dell'app.
     */
    public function failed(?Throwable $exception): void
    {
        $log = EmailLog::query()->find($this->logId);

        if ($log?->status === EmailStatus::Pending) {
            $this->close($log, EmailStatus::Failed, 'Non è partita in tempo: controlla la connessione e inviala di nuovo.');
        }
    }

    private function close(EmailLog $log, EmailStatus $status, ?string $error = null): void
    {
        $log->forceFill([
            'status' => $status,
            'error' => $error,
            'sent_at' => $status === EmailStatus::Sent ? now() : null,
        ])->save();
    }
}
