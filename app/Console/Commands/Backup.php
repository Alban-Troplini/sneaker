<?php

namespace App\Console\Commands;

use App\Exceptions\ServerProblem;
use App\Services\BackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Lo avvia l'Utilità di pianificazione di Windows, due volte al giorno.
 */
#[Signature('app:backup')]
#[Description('Crea un backup di database, foto e configurazione, e lo copia sul disco esterno')]
class Backup extends Command
{
    public function handle(BackupService $backups): int
    {
        try {
            $result = $backups->run();
        } catch (ServerProblem $problem) {
            report($problem);
            $this->components->error($problem->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Backup riuscito: {$result['file']}");

        foreach ($result['copies'] as $folder) {
            $this->components->info("Copiato in {$folder}.");
        }

        if ($result['copies'] === []) {
            $this->components->warn($result['copy_error'] ?? 'Nessuna copia fuori dal server: scrivi BACKUP_COPIES nel file .env.');
        }

        return self::SUCCESS;
    }
}
