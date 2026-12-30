<?php

namespace App\Console\Commands;

use App\Exceptions\ServerProblem;
use App\Support\Server\ShopCertificate;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\password;

#[Signature('app:certificate {folder : La cartella dei certificati} {address* : Indirizzo del server, per esempio 192.168.1.10}')]
#[Description('Crea o rinnova il certificato HTTPS del server')]
class Certificate extends Command
{
    /** Gli indirizzi per cui l'autorità può firmare: solo reti private. */
    private const ADDRESS = '/^(10\.\d+\.\d+\.\d+|172\.(1[6-9]|2\d|3[01])\.\d+\.\d+|192\.168\.\d+\.\d+|127\.0\.0\.1|localhost|[a-z0-9-]+\.(lan|local|internal))$/';

    public function handle(): int
    {
        $addresses = array_values(array_map(strtolower(...), (array) $this->argument('address')));

        foreach ($addresses as $address) {
            if (preg_match(self::ADDRESS, $address) !== 1) {
                $this->components->error("{$address} non è un indirizzo della rete interna.");

                return self::FAILURE;
            }
        }

        if ($addresses === []) {
            return self::FAILURE;
        }

        try {
            $certificate = new ShopCertificate((string) $this->argument('folder'));

            if (! $certificate->hasAuthority()) {
                $this->components->info('Creo l\'autorità del negozio. Scegli una password lunga e scrivila su carta: serve a ogni rinnovo.');
                $password = password(label: 'Password dell\'autorità', required: true, validate: fn (string $value) => mb_strlen($value) < 12 ? 'Almeno 12 caratteri.' : null);

                if (password(label: 'Ripetila') !== $password) {
                    throw new ServerProblem('Le due password sono diverse: ricomincia.');
                }

                $certificate->createAuthority($password);
            } elseif (! $certificate->hasAuthorityKey()) {
                throw new ServerProblem('Manca '.ShopCertificate::AUTHORITY_KEY.': rimettilo nella cartella dalla chiavetta dove lo hai conservato.');
            } else {
                $password = password(label: 'Password dell\'autorità');
            }

            $expires = $certificate->issue($addresses, $password);
        } catch (ServerProblem $problem) {
            $this->components->error($problem->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Certificato pronto per '.implode(', ', $addresses).". Scade il {$expires->format('d/m/Y')}: segnalo sul calendario un mese prima.");
        $this->line('  Sui dispositivi si installa solo '.ShopCertificate::AUTHORITY.', una volta sola.');
        $this->line('  Sposta '.ShopCertificate::AUTHORITY_KEY.' sulla chiavetta che tieni a casa: sul server non serve.');

        return self::SUCCESS;
    }
}
