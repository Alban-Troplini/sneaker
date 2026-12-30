<?php

/*
 * Il server del negozio. I valori stanno nel file `.env` e li scrive
 * `php artisan app:install`.
 */
return [

    // La cartella con mysqldump e mysql. Vuota se il sistema li trova da solo.
    'mysql_bin' => env('MYSQL_BIN', ''),

    'backup' => [
        // Dove nascono i backup, sul server.
        'folder' => env('BACKUP_FOLDER') ?: storage_path('app/backup'),

        // Dove si copiano: più cartelle separate da virgola, per esempio due chiavette usate a turno.
        'copies' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_COPIES', ''))))),

        // Chiude i file di backup. Va conservata su carta: senza, non si aprono.
        'password' => env('BACKUP_PASSWORD', ''),
    ],

];
