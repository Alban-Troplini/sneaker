<?php

namespace App\Console\Commands;

use App\Console\AsksRootPassword;
use App\Exceptions\ServerProblem;
use App\Support\Server\EnvFile;
use App\Support\Server\MysqlTools;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;

use function Laravel\Prompts\text;

/**
 * Prepara il database e i segreti sul server. Si può ripetere: ciò che c'è già
 * resta com'è.
 */
#[Signature('app:install')]
#[Description('Prepara chiave, database, utente MySQL e password dei backup sul server')]
class Install extends Command
{
    use AsksRootPassword;

    public function handle(MysqlTools $mysql): int
    {
        try {
            $env = new EnvFile;
            $database = $env->get('DB_DATABASE') ?: 'sneaker';
            $mysql->checkName($database);

            if ($env->get('APP_KEY') === '') {
                $key = 'base64:'.base64_encode(Encrypter::generateKey(config()->string('app.cipher')));
                $env->set(['APP_KEY' => $key]);
                config(['app.key' => $key]);
                $this->components->info('Chiave dell\'app creata.');
            }

            $root = $this->connectAsRoot($mysql, null);
            $root->statement("create database if not exists `{$database}` character set utf8mb4 collate utf8mb4_unicode_ci");
            $this->createUser($root, $env, $database);

            config(['database.connections.'.MysqlTools::ROOT.'.database' => $database]);
            $root->disconnect();
            $this->call('migrate', ['--database' => MysqlTools::ROOT, '--force' => true]);

            $this->createBackupPassword($env);
        } catch (ServerProblem $problem) {
            $this->components->error($problem->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Database pronto. Se è la prima volta, crea il tuo accesso: php artisan app:admin tua@email.it');

        return self::SUCCESS;
    }

    /**
     * L'utente dell'app legge e scrive righe, e basta: non crea, non cambia e
     * non elimina tabelle. Vale anche per i database ripristinati, che si
     * chiamano `sneaker_` e la data.
     */
    private function createUser(Connection $root, EnvFile $env, string $database): void
    {
        $user = 'sneaker';

        if ($env->get('DB_USERNAME') === $user && $env->get('DB_PASSWORD') !== '') {
            $password = $env->get('DB_PASSWORD');
        } else {
            $password = Str::password(32, symbols: false);
        }

        foreach (['localhost', '127.0.0.1'] as $host) {
            $root->statement("create user if not exists '{$user}'@'{$host}' identified by ".$root->getPdo()->quote($password));
            $root->statement("alter user '{$user}'@'{$host}' identified by ".$root->getPdo()->quote($password));
            $root->statement("grant select, insert, update, delete on `sneaker%`.* to '{$user}'@'{$host}'");
        }

        $env->set(['DB_DATABASE' => $database, 'DB_USERNAME' => $user, 'DB_PASSWORD' => $password]);
        $this->components->info('Utente MySQL dell\'app pronto. La sua password è nel file .env: non serve ricordarla.');
    }

    private function createBackupPassword(EnvFile $env): void
    {
        if ($env->get('BACKUP_PASSWORD') !== '') {
            return;
        }

        // Senza lettere e cifre che a penna si confondono.
        $letters = 'abcdefghjkmnpqrstuvwxyz23456789';
        $groups = array_map(fn () => implode('', array_map(fn () => $letters[random_int(0, strlen($letters) - 1)], range(1, 4))), range(1, 6));
        $password = implode('-', $groups);

        $this->components->warn('Password dei backup: scrivila su carta adesso e tienila fuori dal negozio.');
        $this->line("      {$password}");
        $this->line('  Senza questa password i backup non si aprono. Non fotografarla e non metterla sulla chiavetta.');

        while (trim(text(label: 'Rileggila dalla carta e scrivila qui')) !== $password) {
            $this->components->error('Non è uguale: controlla ciò che hai scritto.');
        }

        $env->set(['BACKUP_PASSWORD' => $password]);
        $this->components->info('Password dei backup salvata.');
    }
}
