<?php

namespace App\Services;

use App\Support\MailboxSettings;
use App\Support\ShopSettings;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * La casella del negozio: fatture, email di prova e recupero della password
 * partono tutti da qui. Le impostazioni si rileggono a ogni invio, perché chi
 * lavora la coda resta acceso anche dopo un cambio.
 */
class ShopMailService
{
    private const MAILER = 'shop';

    /** Oltre, il server non risponde: la coda riprova da sola. */
    private const TIMEOUT_SECONDS = 15;

    public function __construct(private ShopSettings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->mailbox()->isReady();
    }

    /**
     * Fa partire tutte le email dalla casella del negozio, se c'è. Altrimenti
     * vale il file `.env`, che in sviluppo le scrive nei log.
     */
    public function use(): Mailer
    {
        $mailbox = $this->settings->mailbox();

        if (! $mailbox->isReady()) {
            return Mail::mailer();
        }

        config([
            'mail.mailers.'.self::MAILER => $this->config($mailbox),
            'mail.default' => self::MAILER,
        ]);
        Mail::purge(self::MAILER);

        return Mail::mailer();
    }

    public function sendTest(string $recipient): void
    {
        $this->use()->raw(
            "Questa è un'email di prova.\n\nSe la leggi, la casella del negozio è impostata bene e può inviare le fatture.",
            fn (Message $message) => $message->to($recipient)->subject('Email di prova dal negozio'),
        );
    }

    /**
     * Vero se riprovare può bastare: rete assente, server spento o occupato.
     * Un rifiuto definitivo del server ha un codice che comincia con 5.
     */
    public function isTemporary(Throwable $exception): bool
    {
        return $exception instanceof TransportExceptionInterface
            && ! $this->isCertificateProblem($exception)
            && ! $this->isTlsProblem($exception)
            && ($exception->getCode() < 500 || $exception->getCode() > 599);
    }

    /**
     * Perché non è partita, in parole semplici.
     */
    public function explain(Throwable $exception): string
    {
        if (! $exception instanceof TransportExceptionInterface) {
            return 'L\'email non è stata creata per un errore dell\'app: il dettaglio è in storage/logs.';
        }

        $code = $exception->getCode();

        return match (true) {
            $this->isCertificateProblem($exception) => 'Il certificato del server email non è valido: controlla il nome del server.',
            str_contains($exception->getMessage(), 'Failed to authenticate') => 'La casella rifiuta nome utente o password: vanno corretti in Impostazioni.',
            $this->isTlsProblem($exception) => 'Il server email non accetta questo tipo di protezione: prova l\'altra in Impostazioni.',
            $code >= 500 && $code <= 599 => 'Il server email ha rifiutato l\'invio. Controlla l\'indirizzo. Risposta: '.$this->answer($exception),
            $code >= 400 && $code <= 499 => 'Il server email è occupato. Risposta: '.$this->answer($exception),
            default => 'Il server email non si raggiunge: controlla la connessione a internet.',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function config(MailboxSettings $mailbox): array
    {
        return [
            'transport' => 'smtp',
            'scheme' => $mailbox->encryption === MailboxSettings::TLS ? 'smtps' : 'smtp',
            'host' => $mailbox->host,
            'port' => $mailbox->port,
            'username' => $mailbox->username,
            'password' => $mailbox->password,
            'timeout' => self::TIMEOUT_SECONDS,
            // Con STARTTLS la password non parte mai in chiaro: senza protezione l'invio si ferma.
            'auto_tls' => $mailbox->encryption === MailboxSettings::STARTTLS,
            'require_tls' => $mailbox->encryption === MailboxSettings::STARTTLS,
            'local_domain' => parse_url(config()->string('app.url'), PHP_URL_HOST) ?: null,
            'from' => [
                'address' => $mailbox->from,
                'name' => $this->settings->company()->name ?? config()->string('app.name'),
            ],
        ];
    }

    private function isCertificateProblem(Throwable $exception): bool
    {
        return str_contains($exception->getMessage(), 'certificate');
    }

    /** Il server non offre la protezione scelta: riprovare non basta. */
    private function isTlsProblem(Throwable $exception): bool
    {
        return str_contains($exception->getMessage(), 'TLS required') || str_contains($exception->getMessage(), 'with STARTTLS');
    }

    /** Il testo del server, senza il resto del messaggio tecnico. */
    private function answer(Throwable $exception): string
    {
        $message = $exception->getMessage();

        return Str::limit(preg_match('/with message "(.+)"/s', $message, $found) === 1 ? trim($found[1]) : $message, 200);
    }
}
