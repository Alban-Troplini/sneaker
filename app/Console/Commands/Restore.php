<?php

namespace App\Console\Commands;

use App\Console\AsksRootPassword;
use App\Exceptions\ServerProblem;
use App\Services\BackupService;
use App\Services\RestoreService;
use App\Support\Server\EnvFile;
use App\Support\Server\MysqlTools;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

#[Signature('app:restore {file? : Il file del backup; se manca si sceglie da un elenco}')]
#[Description('Ripristina un backup in un database nuovo, senza toccare quello del negozio')]
class Restore extends Command
{
    use AsksRootPassword;

    public function handle(BackupService $backups, RestoreService $restores, MysqlTools $mysql): int
    {
        try {
            return $this->restore($backups, $restores, $mysql);
        } catch (ServerProblem $problem) {
            $this->components->error($problem->getMessage());

            return self::FAILURE;
        }
    }

    private function restore(BackupService $backups, RestoreService $restores, MysqlTools $mysql): int
    {
        $file = $this->argument('file') ?? $this->choose($backups);
        $zip = $this->openZip($backups, $file);
        $info = $backups->info($zip);
        $database = 'sneaker_'.now()->format('Ymd_His');

        $this->components->info("Il backup torna in un database nuovo, {$database}. Quello del negozio non viene toccato.");

        $result = $restores->restore($zip, $this->connectAsRoot($mysql, null), $database);

        $this->table(['', 'Nel backup', 'Ripristinato'], array_map(
            fn (string $name) => [$name, $info['numbers'][$name] ?? '-', $result['numbers'][$name] ?? '-'],
            array_values(array_unique([...array_keys($info['numbers']), ...array_keys($result['numbers'])])),
        ));

        if ($result['numbers'] === $info['numbers']) {
            $this->components->info('I numeri sono gli stessi.');
        } elseif (! $info['exact']) {
            $this->components->warn('Durante il backup si stava vendendo: qualche numero può essere più alto di poco.');
        } else {
            $this->components->error('I numeri NON sono gli stessi: non usare questo database.');

            return self::FAILURE;
        }

        foreach ($result['problems'] as $problem) {
            $this->components->error('Da controllare: '.$problem);
        }

        if ($result['problems'] === []) {
            $this->components->info('Giacenze, pagamenti, numerazione delle fatture e foto tornano.');
        }

        return $this->offerSwitch($backups, $restores, $zip, $database);
    }

    /**
     * Il passo che cambia i dati del negozio: si fa solo scrivendo il nome del database.
     */
    private function offerSwitch(BackupService $backups, RestoreService $restores, \ZipArchive $zip, string $database): int
    {
        $current = (new EnvFile)->get('DB_DATABASE');

        $this->newLine();
        $this->components->warn("Il negozio usa ancora {$current}. Se era solo una prova, premi Invio e hai finito.");
        $this->line('  Se invece il negozio deve usare i dati ripristinati, chiudi le casse e scrivi');
        $this->line("  il nome del nuovo database. Le vendite fatte dopo il backup resteranno solo in {$current}.");

        $answer = text(label: "Scrivi {$database} per usarlo, oppure premi Invio");

        if (trim($answer) !== $database) {
            $this->components->info("Non è cambiato niente: il negozio usa {$current}.");

            return self::SUCCESS;
        }

        // Una copia di com'è adesso, se c'è ancora qualcosa da copiare.
        try {
            $this->components->info('Prima faccio un backup di com\'è adesso.');
            $backups->run();
        } catch (Throwable $exception) {
            $this->components->warn('Il backup di adesso non è riuscito: '.$exception->getMessage());
            $this->line("  Il database {$current} resta comunque sul server, se MySQL lo legge ancora.");

            if (trim(text(label: 'Scrivi CONTINUA per andare avanti lo stesso')) !== 'CONTINUA') {
                return self::FAILURE;
            }
        }

        $restores->switchTo($zip, $database);
        $this->components->info("Fatto: il negozio usa {$database}.");
        $this->line("  Per tornare indietro: nel file .env scrivi DB_DATABASE={$current}, poi php artisan config:cache.");
        $this->line('  Adesso riavvia il server, così anche la coda delle email usa i dati nuovi.');

        return self::SUCCESS;
    }

    private function choose(BackupService $backups): string
    {
        $folders = [config()->string('shop.backup.folder'), ...config()->array('shop.backup.copies')];
        $options = [];

        foreach ($folders as $folder) {
            foreach ($backups->list(rtrim(strval($folder), '/\\')) as $file => $moment) {
                $options[$file] = $moment->format('d/m/Y H:i')." - {$file}";
            }
        }

        if ($options === []) {
            throw new ServerProblem('Nessun backup trovato. Indica il file: php artisan app:restore E:\\sneaker-backup\\nome.zip');
        }

        return (string) select(label: 'Quale backup?', options: $options, scroll: 15);
    }

    private function openZip(BackupService $backups, string $file): \ZipArchive
    {
        // Su questo server la password c'è già; su un computer nuovo si legge dalla carta.
        if (($known = config()->string('shop.backup.password')) !== '') {
            try {
                return $backups->open($file, $known);
            } catch (ServerProblem $problem) {
                if (! is_file($file)) {
                    throw $problem;
                }
            }
        }

        return $backups->open($file, trim(password(label: 'Password dei backup')));
    }
}
