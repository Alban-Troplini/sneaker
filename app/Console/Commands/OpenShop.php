<?php

namespace App\Console\Commands;

use App\Console\AsksRootPassword;
use App\Exceptions\ServerProblem;
use App\Models\User;
use App\Services\BackupService;
use App\Services\ShopOpeningService;
use App\Support\Server\MysqlTools;
use App\Support\Server\ShopNumbers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\text;

/**
 * Una volta sola, finita la prova generale.
 */
#[Signature('app:open-shop')]
#[Description('Elimina i dati di prova prima dell\'apertura. Funziona una volta sola')]
class OpenShop extends Command
{
    use AsksRootPassword;

    private const CONFIRMATION = 'ELIMINA LE PROVE';

    public function handle(ShopOpeningService $opening, BackupService $backups, MysqlTools $mysql): int
    {
        try {
            if (($openedAt = $opening->openedAt(DB::connection())) !== null) {
                throw new ServerProblem("Il negozio è già aperto dal {$openedAt}: i suoi dati non si cancellano.");
            }

            return $this->open($opening, $backups, $mysql);
        } catch (ServerProblem $problem) {
            $this->components->error($problem->getMessage());

            return self::FAILURE;
        }
    }

    private function open(ShopOpeningService $opening, BackupService $backups, MysqlTools $mysql): int
    {
        $this->components->info('Dati presenti adesso in '.$this->shopDatabase());
        $this->table([], array_map(null, array_keys($numbers = (new ShopNumbers(DB::connection()))->all()), $numbers));

        $keepCatalog = confirm(
            label: 'Prodotti, categorie, marche, fornitori e voti sono già quelli veri e vuoi tenerli?',
            default: false,
            yes: 'Sì, tienili',
            no: 'No, eliminali',
        );

        $removed = [];

        foreach (User::query()->with('role')->orderBy('id')->get() as $user) {
            if (! confirm(label: "Utente {$user->name} ({$user->role->name}): è una persona vera?", yes: 'Sì, tienilo', no: 'No, eliminalo')) {
                $removed[] = $user->id;
            }
        }

        $this->components->warn('Sto per eliminare vendite, resi, fatture, movimenti, carichi, stampe, promozioni e aperture di cassa.');
        $this->line($keepCatalog ? '  Prodotti e fornitori restano, con giacenza zero.' : '  Elimino anche prodotti, categorie, marche, fornitori, voti e foto.');
        $this->line('  Restano taglie, casse, stampanti e impostazioni. Utenti da eliminare: '.count($removed).'.');

        if (trim(text(label: 'Scrivi '.self::CONFIRMATION.' per confermare')) !== self::CONFIRMATION) {
            $this->components->info('Non è cambiato niente.');

            return self::SUCCESS;
        }

        $root = $this->connectAsRoot($mysql, $this->shopDatabase());
        $backup = $backups->run();
        $this->components->info("Com'era prima è in {$backup['file']}.");

        $opening->open($root, $keepCatalog, $removed);

        $this->components->info('Fatto: la numerazione parte da 1. Da ora questo comando non funziona più.');
        $this->line('  Butta etichette e ricevute di prova: i loro codici saranno usati di nuovo.');
        $this->line('  Svuota anche la cartella di stampa, così non esce nessun documento di prova.');

        return self::SUCCESS;
    }
}
