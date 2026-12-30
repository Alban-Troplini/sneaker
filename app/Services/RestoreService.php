<?php

namespace App\Services;

use App\Exceptions\ServerProblem;
use App\Support\Server\EnvFile;
use App\Support\Server\MysqlTools;
use App\Support\Server\ShopNumbers;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Ripristina un backup sempre in un database nuovo e vuoto: quello del negozio
 * non viene mai toccato. Solo dopo, e a parte, si può dire all'app di usare
 * il nuovo; quello di prima resta lì e si può tornare indietro.
 */
class RestoreService
{
    public function __construct(private BackupService $backups, private MysqlTools $mysql) {}

    /**
     * Riempie un database nuovo. `root` è già collegato con MysqlTools.
     *
     * @return array{numbers: array<string, string>, problems: list<string>}
     */
    public function restore(ZipArchive $zip, Connection $root, string $database): array
    {
        $this->backups->verify($zip);
        $this->mysql->createEmpty($root, $database);

        config(['database.connections.'.MysqlTools::ROOT.'.database' => $database]);
        DB::purge(MysqlTools::ROOT);
        $restored = DB::connection(MysqlTools::ROOT);

        $work = storage_path('app/ripristino-in-corso');
        File::deleteDirectory($work);
        File::makeDirectory($work, 0700, true);

        try {
            if (! $zip->extractTo($work, BackupService::DATABASE)) {
                throw new ServerProblem('Il database non esce dal backup: controlla lo spazio libero sul disco.');
            }

            $this->mysql->import(MysqlTools::ROOT, $work.DIRECTORY_SEPARATOR.BackupService::DATABASE);
        } finally {
            // Qui il database è in chiaro: non deve restare sul disco.
            File::deleteDirectory($work);
        }

        // Chi era collegato e i blocchi di allora non valgono più.
        foreach (['sessions', 'cache', 'cache_locks', 'password_reset_tokens'] as $table) {
            $restored->table($table)->delete();
        }

        $numbers = new ShopNumbers($restored);

        return [
            'numbers' => $numbers->all(),
            'problems' => [...$numbers->problems(), ...$this->missingPhotos($zip, $numbers->photos())],
        ];
    }

    /**
     * Da qui l'app usa il database ripristinato. Rimette le foto che mancano e
     * la chiave dell'app di allora, che serve per la password della casella.
     */
    public function switchTo(ZipArchive $zip, string $database): void
    {
        $this->mysql->checkName($database);
        $this->restorePhotos($zip);

        $key = EnvFile::read((string) $zip->getFromName(BackupService::ENVIRONMENT), 'APP_KEY');
        (new EnvFile)->set(['DB_DATABASE' => $database, ...($key === '' ? [] : ['APP_KEY' => $key])]);

        self::reloadConfiguration();
    }

    /**
     * Fa leggere di nuovo il file `.env` a chi usa la copia preparata.
     */
    public static function reloadConfiguration(): void
    {
        if (app()->configurationIsCached()) {
            Artisan::call('config:cache');
        }
    }

    private function restorePhotos(ZipArchive $zip): void
    {
        $disk = Storage::disk('local');

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            // Il nome di una foto è casuale e non cambia mai contenuto: se c'è già, è la stessa.
            if (preg_match('/^'.BackupService::PHOTOS.'\/[A-Za-z0-9._-]+$/', $name) !== 1 || $disk->exists($name)) {
                continue;
            }

            $photo = $zip->getFromIndex($index);

            if ($photo === false || ! $disk->put($name, $photo)) {
                throw new ServerProblem("La foto {$name} non è stata rimessa: controlla lo spazio libero.");
            }
        }
    }

    /**
     * @param  list<string>  $photos
     * @return list<string>
     */
    private function missingPhotos(ZipArchive $zip, array $photos): array
    {
        $missing = count(array_filter($photos, fn (string $photo) => $zip->locateName($photo) === false));

        return $missing === 0 ? [] : ["foto di prodotti che mancano nel backup: {$missing}"];
    }
}
