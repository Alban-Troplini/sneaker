<?php

namespace App\Console\Commands;

use App\Services\PrintService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Da eseguire una volta al giorno con l'Utilità di pianificazione di Windows.
 */
#[Signature('app:clean-prints')]
#[Description('Elimina i PDF stampati da più di 30 giorni')]
class CleanPrints extends Command
{
    public function handle(PrintService $prints): int
    {
        try {
            $deleted = $prints->clean();
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("File eliminati: {$deleted}.");

        return self::SUCCESS;
    }
}
