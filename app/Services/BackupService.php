<?php

namespace App\Services;

use App\Exceptions\ServerProblem;
use App\Support\Server\BackupStatus;
use App\Support\Server\EnvFile;
use App\Support\Server\MysqlTools;
use App\Support\Server\ShopNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDOException;
use Throwable;
use ZipArchive;

/**
 * Unico punto che crea, apre ed elimina i backup. Un backup è un file ZIP
 * chiuso con password (AES-256) e contiene il database, le foto, il file
 * `.env` con la `APP_KEY` e i numeri del negozio in quel momento.
 */
class BackupService
{
    /** Tutti i backup di questi ultimi giorni si tengono. */
    public const KEEP_DAYS = 30;

    /** Poi ne resta uno al mese, l'ultimo, per questi mesi. */
    public const KEEP_MONTHS = 12;

    public const DATABASE = 'database.sql';

    public const ENVIRONMENT = 'server.env';

    public const INFO = 'info.json';

    public const PHOTOS = 'products';

    private const FILE_NAME = '/^sneaker_(\d{8}_\d{6})\.zip$/';

    public function __construct(private MysqlTools $mysql, private BackupStatus $status) {}

    /**
     * Crea un backup, lo rilegge, lo copia fuori e toglie quelli vecchi.
     *
     * @return array{file: string, copies: list<string>, copy_error: string|null}
     */
    public function run(): array
    {
        $lock = fopen(storage_path('app/backup.lock'), 'c');

        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new ServerProblem('Un altro backup è già in corso: aspetta che finisca.');
        }

        try {
            $file = $this->create();
            $this->status->write(['succeeded_at' => now()->toIso8601String(), 'file' => basename($file), 'error' => null]);
        } catch (Throwable $exception) {
            $problem = match (true) {
                $exception instanceof ServerProblem => $exception,
                $exception instanceof PDOException => new ServerProblem('MySQL non risponde: controlla che il servizio sia avviato.', previous: $exception),
                default => new ServerProblem('Il backup si è fermato per un errore. Il dettaglio è in storage/logs.', previous: $exception),
            };
            $this->status->write(['error' => $problem->getMessage()]);

            throw $problem;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        [$copies, $copyError] = $this->copy($file);
        $this->status->write([...($copies === [] ? [] : ['copied_at' => now()->toIso8601String()]), 'copy_error' => $copyError]);

        foreach ([dirname($file), ...$copies] as $folder) {
            $this->prune($folder);
        }

        return ['file' => $file, 'copies' => $copies, 'copy_error' => $copyError];
    }

    /**
     * I backup di una cartella, dal più recente.
     *
     * @return array<string, CarbonImmutable> momento per percorso
     */
    public function list(string $folder): array
    {
        $found = [];

        foreach (is_dir($folder) ? (scandir($folder) ?: []) : [] as $name) {
            if (preg_match(self::FILE_NAME, $name, $parts) === 1) {
                $moment = Date::createFromFormat('Ymd_His', $parts[1], config()->string('app.timezone'));

                if ($moment !== null) {
                    $found[$folder.DIRECTORY_SEPARATOR.$name] = $moment->toImmutable();
                }
            }
        }

        arsort($found);

        return $found;
    }

    /**
     * Apre un backup con la sua password e controlla che sia intero.
     */
    public function open(string $file, #[\SensitiveParameter] string $password): ZipArchive
    {
        $zip = new ZipArchive;

        if (! is_file($file) || $zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new ServerProblem("Il file {$file} non c'è o non è un backup.");
        }

        $zip->setPassword($password);

        if ($zip->getFromName(self::INFO) === false) {
            throw new ServerProblem($zip->locateName(self::INFO) === false
                ? 'Questo file non è un backup di questa app.'
                : 'La password del backup non è giusta.');
        }

        return $zip;
    }

    /**
     * @return array{created_at: string, numbers: array<string, string>, exact: bool}
     */
    public function info(ZipArchive $zip): array
    {
        return json_decode((string) $zip->getFromName(self::INFO), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Rilegge ogni file dentro il backup: un disco che si guasta si scopre qui.
     */
    public function verify(ZipArchive $zip): void
    {
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            $size = $zip->statIndex($index)['size'] ?? 0;
            // Un byte rovinato dà un avviso di PHP: qui diventa il messaggio più sotto.
            $stream = @$zip->getStreamIndex($index);
            $read = 0;

            while ($stream !== false && ! feof($stream)) {
                $chunk = @fread($stream, 1 << 20);

                if ($chunk === false || $chunk === '') {
                    break;
                }

                $read += strlen($chunk);
            }

            if ($stream === false || $read !== $size) {
                throw new ServerProblem("Il backup è rovinato: {$name} non si legge per intero.");
            }

            fclose($stream);
        }
    }

    /**
     * Elimina i backup vecchi. Il più recente resta sempre, anche se vecchissimo.
     */
    public function prune(string $folder): void
    {
        $backups = $this->list($folder);
        $months = [];

        foreach ($backups as $file => $moment) {
            $month = $moment->format('Y-m');
            $isNewest = $months === [];
            $isLastOfMonth = ! isset($months[$month]);
            $months[$month] = true;

            if ($isNewest
                || $moment->isAfter(now()->subDays(self::KEEP_DAYS))
                || ($isLastOfMonth && $moment->isAfter(now()->subMonthsNoOverflow(self::KEEP_MONTHS)))) {
                continue;
            }

            @unlink($file);
        }
    }

    private function create(): string
    {
        $password = config()->string('shop.backup.password');
        $folder = rtrim(config()->string('shop.backup.folder'), '/\\');

        if (strlen($password) < 16) {
            throw new ServerProblem('Manca la password dei backup nel file .env: la crea php artisan app:install.');
        }

        if (! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256)) {
            throw new ServerProblem('Questo PHP non sa chiudere i file ZIP con password.');
        }

        if (! is_dir($folder) && ! @mkdir($folder, 0700, true)) {
            throw new ServerProblem("La cartella dei backup {$folder} non esiste e non riesco a crearla.");
        }

        $work = storage_path('app/backup-in-corso');
        $file = $folder.DIRECTORY_SEPARATOR.'sneaker_'.now()->format('Ymd_His').'.zip';
        File::deleteDirectory($work);
        File::makeDirectory($work, 0700, true);

        try {
            $this->fill($work);
            $this->pack($work, $file.'.tmp', $password);

            // Un backup mai riletto è solo una speranza.
            $zip = $this->open($file.'.tmp', $password);
            $this->verify($zip);
            $zip->close();

            if (! @rename($file.'.tmp', $file)) {
                throw new ServerProblem("Non riesco a scrivere in {$folder}.");
            }
        } finally {
            // Qui il database è in chiaro: non deve restare sul disco.
            File::deleteDirectory($work);
            @unlink($file.'.tmp');
        }

        return $file;
    }

    /**
     * Mette in una cartella di lavoro tutto ciò che va nel backup.
     */
    private function fill(string $work): void
    {
        $connection = config()->string('database.default');
        $numbers = new ShopNumbers(DB::connection($connection));

        // Le foto prima e dopo il database: una foto cambiata nel frattempo c'è comunque.
        $this->copyPhotos($work);
        $before = $numbers->all();
        $this->mysql->dump($connection, $work.DIRECTORY_SEPARATOR.self::DATABASE);
        $after = $numbers->all();
        $this->copyPhotos($work);

        File::put($work.DIRECTORY_SEPARATOR.self::ENVIRONMENT, (new EnvFile)->content());
        File::put($work.DIRECTORY_SEPARATOR.self::INFO, json_encode([
            'created_at' => now()->toIso8601String(),
            'numbers' => $before,
            // Falso se intanto si vendeva: allora i numeri del backup stanno tra questi e quelli dopo.
            'exact' => $before === $after,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function copyPhotos(string $work): void
    {
        $disk = Storage::disk('local');
        $folder = $work.DIRECTORY_SEPARATOR.self::PHOTOS;
        File::ensureDirectoryExists($folder);

        foreach ($disk->files(self::PHOTOS) as $photo) {
            $target = $folder.DIRECTORY_SEPARATOR.basename($photo);

            // Se è appena stata sostituita non c'è più, e il database lo sa.
            if (! is_file($target)) {
                @copy($disk->path($photo), $target);
            }
        }
    }

    private function pack(string $work, string $file, #[\SensitiveParameter] string $password): void
    {
        $zip = new ZipArchive;

        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new ServerProblem('Non riesco a scrivere nella cartella dei backup: controlla permessi e spazio libero.');
        }

        $zip->setPassword($password);

        foreach (File::allFiles($work) as $item) {
            $name = str_replace('\\', '/', $item->getRelativePathname());
            $zip->addFile($item->getPathname(), $name);
            $zip->setEncryptionName($name, ZipArchive::EM_AES_256);
        }

        if (! @$zip->close()) {
            throw new ServerProblem('Il backup non è stato scritto per intero: controlla lo spazio libero sul disco.');
        }
    }

    /**
     * Copia il file in ogni cartella esterna che c'è. Ne basta una: due
     * chiavette usate a turno non sono mai collegate insieme.
     *
     * @return array{list<string>, string|null}
     */
    private function copy(string $file): array
    {
        $folders = array_map(fn (mixed $folder) => rtrim(strval($folder), '/\\'), config()->array('shop.backup.copies'));
        $done = [];
        $errors = [];

        foreach ($folders as $folder) {
            // La cartella la crea chi prepara il disco: se manca, il disco non è quello giusto o non è collegato.
            if (! is_dir($folder)) {
                $errors[] = "Il disco con la cartella {$folder} non è collegato.";

                continue;
            }

            $target = $folder.DIRECTORY_SEPARATOR.basename($file);

            if (@copy($file, $target.'.tmp') && hash_file('sha256', $target.'.tmp') === hash_file('sha256', $file) && @rename($target.'.tmp', $target)) {
                $done[] = $folder;
            } else {
                @unlink($target.'.tmp');
                $errors[] = "La copia in {$folder} non è riuscita: controlla lo spazio libero.";
            }
        }

        return [$done, $done !== [] || $errors === [] ? null : Str::limit(implode(' ', $errors), 400)];
    }
}
