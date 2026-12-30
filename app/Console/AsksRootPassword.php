<?php

namespace App\Console;

use App\Exceptions\ServerProblem;
use App\Support\Server\MysqlTools;
use Illuminate\Database\Connection;

use function Laravel\Prompts\password;

/**
 * La password di `root` si scrive ogni volta e non si salva: chi entrasse
 * nell'app non potrebbe comunque cambiare o cancellare le tabelle.
 */
trait AsksRootPassword
{
    protected function connectAsRoot(MysqlTools $mysql, ?string $database): Connection
    {
        foreach (range(1, 3) as $attempt) {
            try {
                return $mysql->connectAsRoot(password(label: 'Password di root di MySQL'), $database);
            } catch (ServerProblem $problem) {
                $this->components->error($problem->getMessage());
            }
        }

        throw new ServerProblem('Troppi tentativi: ricomincia quando hai la password giusta.');
    }

    protected function shopDatabase(): string
    {
        return config()->string('database.connections.mysql.database');
    }
}
