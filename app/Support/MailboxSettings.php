<?php

namespace App\Support;

/**
 * La casella del negozio, com'è nelle impostazioni. La password sta qui solo
 * per aprire la connessione: non va mai mandata a una pagina.
 */
readonly class MailboxSettings
{
    /** STARTTLS, di solito sulla porta 587. */
    public const STARTTLS = 'starttls';

    /** TLS dall'inizio, di solito sulla porta 465. */
    public const TLS = 'tls';

    public const NONE = 'nessuna';

    public const ENCRYPTIONS = [self::STARTTLS, self::TLS, self::NONE];

    public function __construct(
        public ?string $host,
        public int $port,
        public string $encryption,
        public ?string $username,
        #[\SensitiveParameter] public ?string $password,
        /** L'indirizzo da cui partono le email. */
        public ?string $from,
    ) {}

    public function isReady(): bool
    {
        return $this->host !== null && $this->from !== null
            && ($this->username === null || $this->password !== null);
    }
}
