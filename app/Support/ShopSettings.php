<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Le impostazioni del negozio, con il valore da usare finché nessuno le cambia.
 */
class ShopSettings
{
    private const PRINT_FOLDER = 'print_folder';

    private const DEFAULTS = [
        self::PRINT_FOLDER => 'C:\scontrini',
    ];

    public function printFolder(): string
    {
        return $this->get(self::PRINT_FOLDER);
    }

    public function setPrintFolder(string $folder): void
    {
        $this->set(self::PRINT_FOLDER, $folder);
    }

    /**
     * @param  key-of<self::DEFAULTS>  $key
     */
    private function get(string $key): string
    {
        return Setting::query()->where('key', $key)->value('value') ?? self::DEFAULTS[$key];
    }

    /**
     * @param  key-of<self::DEFAULTS>  $key
     */
    private function set(string $key, string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
