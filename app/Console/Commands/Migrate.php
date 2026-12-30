<?php

namespace App\Console\Commands;

use App\Console\AsksRootPassword;
use App\Exceptions\ServerProblem;
use App\Support\Server\MysqlTools;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Le migrazioni con la password di `root`: l'utente dell'app non può cambiare
 * le tabelle.
 */
#[Signature('app:migrate')]
#[Description('Aggiorna le tabelle del database sul server')]
class Migrate extends Command
{
    use AsksRootPassword;

    public function handle(MysqlTools $mysql): int
    {
        try {
            $this->connectAsRoot($mysql, $this->shopDatabase());
        } catch (ServerProblem $problem) {
            $this->components->error($problem->getMessage());

            return self::FAILURE;
        }

        return $this->call('migrate', ['--database' => MysqlTools::ROOT, '--force' => true]);
    }
}
