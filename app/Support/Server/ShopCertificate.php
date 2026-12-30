<?php

namespace App\Support\Server;

use App\Exceptions\ServerProblem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use OpenSSLCertificateSigningRequest;
use SensitiveParameter;

/**
 * I certificati HTTPS del negozio. L'autorità si installa una volta su ogni
 * dispositivo e dura dieci anni; il certificato del server lo firma lei e si
 * rinnova senza toccare i dispositivi.
 *
 * L'autorità può firmare solo indirizzi di reti private: anche se qualcuno
 * rubasse la sua chiave, non potrebbe imitare un sito di internet.
 */
class ShopCertificate
{
    public const AUTHORITY = 'autorita-negozio.crt';

    public const AUTHORITY_KEY = 'autorita-negozio.key';

    public const CERTIFICATE = 'server.crt';

    public const KEY = 'server.key';

    private const AUTHORITY_DAYS = 3650;

    /** Android e Windows accettano anche di più; oltre 825 altri dispositivi no. */
    private const CERTIFICATE_DAYS = 800;

    public function __construct(private string $folder) {}

    public function hasAuthority(): bool
    {
        return is_file($this->path(self::AUTHORITY));
    }

    public function hasAuthorityKey(): bool
    {
        return is_file($this->path(self::AUTHORITY_KEY));
    }

    public function createAuthority(#[SensitiveParameter] string $password): void
    {
        if ($this->hasAuthority()) {
            throw new ServerProblem('L\'autorità esiste già: rifarla obbligherebbe a reinstallarla su tutti i dispositivi.');
        }

        File::ensureDirectoryExists($this->folder);

        $this->withConfiguration('DNS:localhost', function (string $config) use ($password): void {
            $options = ['config' => $config, 'digest_alg' => 'sha256', 'x509_extensions' => 'authority', 'encrypt_key_cipher' => OPENSSL_CIPHER_AES_256_CBC];
            $key = $this->newKey($config);
            $request = $this->request(['commonName' => 'Autorita del negozio', 'organizationName' => 'Gestione negozio'], $key, $options);
            $authority = $this->check(openssl_csr_sign($request, null, $key, self::AUTHORITY_DAYS, $options, $this->serial()));

            $this->check(openssl_x509_export_to_file($authority, $this->path(self::AUTHORITY)));
            $this->check(openssl_pkey_export_to_file($key, $this->path(self::AUTHORITY_KEY), $password, $options));
        });
    }

    /**
     * Crea o rinnova il certificato del server, per uno o più indirizzi.
     *
     * @param  non-empty-list<string>  $addresses  indirizzi IP o nomi
     * @return CarbonImmutable quando scade
     */
    public function issue(array $addresses, #[SensitiveParameter] string $password): CarbonImmutable
    {
        $authority = openssl_x509_read((string) @file_get_contents($this->path(self::AUTHORITY)));
        $authorityKey = openssl_pkey_get_private((string) @file_get_contents($this->path(self::AUTHORITY_KEY)), $password);

        if (! $authority instanceof OpenSSLCertificate) {
            throw new ServerProblem("Manca il file {$this->path(self::AUTHORITY)}.");
        }

        if (! $authorityKey instanceof OpenSSLAsymmetricKey) {
            throw new ServerProblem('La password dell\'autorità non è giusta, o manca il file '.self::AUTHORITY_KEY.'.');
        }

        $names = implode(',', array_map(
            fn (string $address) => (filter_var($address, FILTER_VALIDATE_IP) !== false ? 'IP:' : 'DNS:').$address,
            $addresses,
        ));

        $this->withConfiguration($names, function (string $config) use ($authority, $authorityKey): void {
            $options = ['config' => $config, 'digest_alg' => 'sha256', 'x509_extensions' => 'server'];
            $key = $this->newKey($config);
            // Un indirizzo qui verrebbe letto come un nome e l'autorità non potrebbe firmarlo.
            $request = $this->request(['commonName' => 'Server del negozio'], $key, $options);
            $certificate = $this->check(openssl_csr_sign($request, $authority, $authorityKey, self::CERTIFICATE_DAYS, $options, $this->serial()));

            $this->check(openssl_x509_export_to_file($certificate, $this->path(self::CERTIFICATE)));
            $this->check(openssl_pkey_export_to_file($key, $this->path(self::KEY), null, $options));
        });

        return $this->expiresAt();
    }

    public function expiresAt(): CarbonImmutable
    {
        $data = openssl_x509_parse((string) @file_get_contents($this->path(self::CERTIFICATE)));

        if ($data === false) {
            throw new ServerProblem('Il certificato del server non c\'è.');
        }

        return Date::createFromTimestamp($data['validTo_time_t'], config()->string('app.timezone'))->toImmutable();
    }

    /**
     * @param  array<string, string>  $subject
     * @param  array<string, mixed>  $options
     */
    private function request(array $subject, OpenSSLAsymmetricKey $key, array $options): OpenSSLCertificateSigningRequest
    {
        $request = openssl_csr_new($subject, $key, $options);

        return $this->check($request instanceof OpenSSLCertificateSigningRequest ? $request : false);
    }

    private function newKey(string $config): OpenSSLAsymmetricKey
    {
        return $this->check(openssl_pkey_new(['config' => $config, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]));
    }

    private function serial(): int
    {
        return random_int(1, PHP_INT_MAX);
    }

    /**
     * OpenSSL vuole le sue opzioni in un file. Uno nostro funziona uguale su
     * ogni computer, senza cercare quello del sistema.
     *
     * @param  callable(string): void  $callback
     */
    private function withConfiguration(string $names, callable $callback): void
    {
        $file = $this->path('openssl.tmp');
        File::put($file, <<<CONF
            [req]
            distinguished_name = subject
            [subject]
            [authority]
            basicConstraints = critical,CA:TRUE,pathlen:0
            keyUsage = critical,keyCertSign,cRLSign
            subjectKeyIdentifier = hash
            nameConstraints = critical,permitted;IP:10.0.0.0/255.0.0.0,permitted;IP:172.16.0.0/255.240.0.0,permitted;IP:192.168.0.0/255.255.0.0,permitted;IP:127.0.0.0/255.0.0.0,permitted;DNS:localhost,permitted;DNS:lan,permitted;DNS:local,permitted;DNS:internal
            [server]
            basicConstraints = critical,CA:FALSE
            keyUsage = critical,digitalSignature,keyEncipherment
            extendedKeyUsage = serverAuth
            subjectKeyIdentifier = hash
            authorityKeyIdentifier = keyid
            subjectAltName = {$names}
            CONF);

        try {
            $callback($file);
        } finally {
            File::delete($file);
        }
    }

    /**
     * @template T
     *
     * @param  T|false  $result
     * @return T
     */
    private function check(mixed $result): mixed
    {
        if ($result === false) {
            throw new ServerProblem('Il certificato non è stato creato. Dettaglio: '.openssl_error_string());
        }

        return $result;
    }

    private function path(string $name): string
    {
        return rtrim($this->folder, '/\\').DIRECTORY_SEPARATOR.$name;
    }
}
