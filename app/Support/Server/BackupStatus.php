<?php

namespace App\Support\Server;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Com'è andato l'ultimo backup. Sta in un file e non nel database: così resta
 * vero anche dopo un ripristino e si scrive anche se MySQL è fermo.
 */
class BackupStatus
{
    /**
     * Dalla chiusura del sabato all'apertura del lunedì passano circa 35 ore:
     * prima di allora un avviso sarebbe un falso allarme.
     */
    public const OLD_AFTER_HOURS = 36;

    /**
     * @param  array<string, string|null>  $changes
     */
    public function write(array $changes): void
    {
        file_put_contents($this->path(), json_encode([...$this->read(), ...$changes], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX);
    }

    /**
     * @return array<string, string|null> succeeded_at, file, error, copied_at, copy_error
     */
    public function read(): array
    {
        $content = @file_get_contents($this->path());
        $data = $content === false ? null : json_decode($content, true);

        return is_array($data) ? $data : [];
    }

    /**
     * Cosa deve sapere l'amministratore, in parole semplici. Sul PC di
     * sviluppo, dove i backup non ci sono, non dice niente.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $status = $this->read();

        if ($status === [] && ! app()->isProduction()) {
            return [];
        }

        $succeeded = $this->moment($status, 'succeeded_at');
        $copied = $this->moment($status, 'copied_at');
        $problems = [];

        if (($status['error'] ?? null) !== null) {
            $problems[] = 'L\'ultimo backup non è riuscito. '.$status['error'];
        }

        if ($succeeded === null) {
            $problems[] = 'Non c\'è ancora nessun backup riuscito.';
        } elseif ($this->isOld($succeeded)) {
            $problems[] = "L'ultimo backup riuscito è del {$succeeded->format('d/m/Y')} alle {$succeeded->format('H:i')}.";
        }

        if (config()->array('shop.backup.copies') === []) {
            $problems[] = 'I backup restano solo sul server: manca la copia su un altro disco.';
        } elseif ($succeeded !== null && ($copied === null || $this->isOld($copied))) {
            $problems[] = ($copied === null
                ? 'Nessun backup è ancora arrivato sul disco esterno. '
                : "L'ultima copia sul disco esterno è del {$copied->format('d/m/Y')}. ").($status['copy_error'] ?? '');
        }

        return array_map(trim(...), $problems);
    }

    private function isOld(CarbonImmutable $moment): bool
    {
        return $moment->isBefore(now()->subHours(self::OLD_AFTER_HOURS));
    }

    /** @param  array<string, string|null>  $status */
    private function moment(array $status, string $key): ?CarbonImmutable
    {
        return isset($status[$key]) ? Date::parse($status[$key])->toImmutable()->setTimezone(config()->string('app.timezone')) : null;
    }

    private function path(): string
    {
        return storage_path('app/backup.json');
    }
}
