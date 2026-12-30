<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cartelle e file `.env` finti: i test non toccano mai quelli del progetto.
 */
trait UsesServerFolders
{
    protected const BACKUP_PASSWORD = 'abcd-efgh-jkmn-pqrs-tuvw-xyz2';

    protected string $server;

    protected function setUpUsesServerFolders(): void
    {
        $this->server = sys_get_temp_dir().DIRECTORY_SEPARATOR.'server-'.Str::lower(Str::random(10));

        foreach (['storage/app/private/products', 'storage/logs', 'backup', 'chiavetta'] as $folder) {
            File::makeDirectory($this->server.'/'.$folder, recursive: true);
        }

        File::put($this->server.'/.env', "APP_NAME=Sneaker\nAPP_KEY=base64:di-prova=\nDB_DATABASE=".config('database.connections.mysql.database')."\nALTRO=\"resta com'è\"\n");
        $this->app->useStoragePath($this->server.'/storage');
        $this->app->useEnvironmentPath($this->server);
        config([
            'filesystems.disks.local.root' => $this->server.'/storage/app/private',
            'shop.backup.folder' => $this->server.'/backup',
            'shop.backup.copies' => [$this->server.'/chiavetta'],
            'shop.backup.password' => self::BACKUP_PASSWORD,
        ]);
        Storage::forgetDisk('local');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->server));
    }
}
