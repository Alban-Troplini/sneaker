<?php

namespace App\Support\Server;

use App\Exceptions\ServerProblem;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * mysqldump e mysql, i programmi installati con il server, e la connessione
 * come `root`. L'app di ogni giorno usa un utente che può solo leggere e
 * scrivere righe: creare e cambiare tabelle richiede la password di `root`,
 * che si scrive ogni volta e non si salva.
 */
class MysqlTools
{
    /** La connessione come `root`, valida solo finché dura il comando. */
    public const ROOT = 'root';

    /** I database che l'app può usare: quello del negozio e quelli ripristinati. */
    public const DATABASE_NAME = '/^sneaker[a-z0-9_]{0,50}$/';

    private const TIMEOUT_SECONDS = 1800;

    /**
     * Si collega come `root` a un database, che può non esistere ancora.
     */
    public function connectAsRoot(#[SensitiveParameter] string $password, ?string $database = null, string $username = 'root'): Connection
    {
        config(['database.connections.'.self::ROOT => [
            ...config()->array('database.connections.mysql'),
            'database' => $database,
            'username' => $username,
            'password' => $password,
        ]]);
        DB::purge(self::ROOT);

        try {
            $connection = DB::connection(self::ROOT);
            $connection->getPdo();
        } catch (\PDOException $exception) {
            throw new ServerProblem(match ((int) $exception->getCode()) {
                1045 => 'MySQL rifiuta questa password.',
                1049 => "Il database {$database} non esiste.",
                default => 'MySQL non risponde: controlla che il servizio sia avviato. Dettaglio: '.$exception->getMessage(),
            });
        }

        return $connection;
    }

    /**
     * Crea un database vuoto. Se esiste già e contiene qualcosa, si rifiuta.
     */
    public function createEmpty(Connection $root, string $database): void
    {
        $this->checkName($database);

        $tables = $root->scalar('select count(*) from information_schema.tables where table_schema = ?', [$database]);

        if ((int) $tables > 0) {
            throw new ServerProblem("Il database {$database} contiene già dei dati: non lo tocco. Scegli un altro nome.");
        }

        $root->statement("create database if not exists `{$database}` character set utf8mb4 collate utf8mb4_unicode_ci");
    }

    /**
     * Copia il database di una connessione in un file. Legge tutto come in un
     * solo istante, senza bloccare chi intanto vende.
     *
     * Il file non contiene `DROP TABLE` né il nome del database: può solo
     * riempire un database vuoto, mai coprirne uno pieno.
     */
    public function dump(string $connection, string $file): void
    {
        $config = $this->config($connection);

        $this->run('mysqldump', $config, [
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--skip-add-drop-table',
            '--no-tablespaces',
            '--set-gtid-purged=OFF',
            '--default-character-set=utf8mb4',
            '--hex-blob',
            '--result-file='.$file,
            $config['database'],
        ], 'La copia del database non è riuscita.');

        if (! str_contains($this->tail($file), '-- Dump completed')) {
            throw new ServerProblem('La copia del database è incompleta: controlla lo spazio libero sul disco.');
        }
    }

    /**
     * Riempie un database vuoto con un file creato da `dump`.
     */
    public function import(string $connection, string $file): void
    {
        $config = $this->config($connection);

        // `source` e non l'ingresso del programma, che su Windows con file grandi può bloccarsi.
        $this->run('mysql', $config, [
            '--default-character-set=utf8mb4',
            '--database='.$config['database'],
            '--execute=source '.str_replace('\\', '/', $file),
        ], 'La lettura del backup non è riuscita.');
    }

    public function checkName(string $database): void
    {
        if (preg_match(self::DATABASE_NAME, $database) !== 1) {
            throw new ServerProblem('Il nome del database deve cominciare con "sneaker" e contenere solo lettere minuscole, numeri e trattini bassi.');
        }
    }

    /**
     * @return array{host: string, port: string, username: string, password: string, database: string}
     */
    private function config(string $connection): array
    {
        $config = config()->array("database.connections.{$connection}");

        if ($config['driver'] !== 'mysql') {
            throw new ServerProblem('Il backup funziona solo con MySQL.');
        }

        return [
            'host' => (string) $config['host'],
            'port' => (string) $config['port'],
            'username' => (string) $config['username'],
            'password' => (string) $config['password'],
            'database' => (string) $config['database'],
        ];
    }

    /**
     * @param  array{host: string, port: string, username: string, password: string, database: string}  $config
     * @param  list<string>  $arguments
     */
    private function run(string $program, array $config, array $arguments, string $problem): void
    {
        $folder = rtrim(config()->string('shop.mysql_bin'), '/\\');

        $result = Process::timeout(self::TIMEOUT_SECONDS)
            // Nell'ambiente e non tra gli argomenti: lì la vedrebbe chiunque apra Gestione attività.
            ->env(['MYSQL_PWD' => $config['password']])
            ->run([
                ($folder === '' ? '' : $folder.DIRECTORY_SEPARATOR).$program,
                // Prima di tutto: un file di opzioni sul PC non deve cambiare il risultato.
                '--no-defaults',
                '--host='.$config['host'],
                '--port='.$config['port'],
                '--user='.$config['username'],
                '--protocol=TCP',
                ...$arguments,
            ]);

        if ($result->failed()) {
            throw new ServerProblem($problem.' Dettaglio: '.(Str::limit(trim($result->errorOutput()), 300) ?: "il programma {$program} non si avvia, controlla MYSQL_BIN nel file .env."));
        }
    }

    private function tail(string $file): string
    {
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            return '';
        }

        fseek($handle, -min(200, (int) filesize($file)), SEEK_END);
        $tail = (string) stream_get_contents($handle);
        fclose($handle);

        return $tail;
    }
}
