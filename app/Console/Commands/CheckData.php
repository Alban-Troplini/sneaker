<?php

namespace App\Console\Commands;

use App\Console\AsksRootPassword;
use App\Exceptions\ServerProblem;
use App\Support\Server\MysqlTools;
use App\Support\Server\ShopNumbers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Controlla i dati del negozio o li confronta, tabella per tabella, con un
 * database ripristinato.
 */
#[Signature('app:check-data {database? : Il database ripristinato da confrontare, a casse ferme}')]
#[Description('Controlla che i conti del negozio tornino, o li confronta con un backup ripristinato')]
class CheckData extends Command
{
    use AsksRootPassword;

    /** Cambiano da sole, anche se nessuno vende. */
    private const VOLATILE = ['sessions', 'cache', 'cache_locks', 'password_reset_tokens'];

    public function handle(MysqlTools $mysql): int
    {
        $shop = new ShopNumbers(DB::connection());
        $problems = [...$shop->problems(), ...$this->missingPhotos($shop)];
        $database = $this->argument('database');

        try {
            if ($database === null) {
                $this->table([], array_map(null, array_keys($numbers = $shop->all()), $numbers));
            } else {
                $mysql->checkName($database);
                $problems = [...$problems, ...$this->compare($shop, new ShopNumbers($this->connectAsRoot($mysql, $database)))];
            }
        } catch (ServerProblem $problem) {
            $this->components->error($problem->getMessage());

            return self::FAILURE;
        }

        foreach ($problems as $problem) {
            $this->components->error($problem);
        }

        if ($problems !== []) {
            return self::FAILURE;
        }

        $this->components->info($database === null ? 'Tutti i conti tornano.' : 'I due database sono identici.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function compare(ShopNumbers $shop, ShopNumbers $other): array
    {
        [$ours, $theirs] = [$shop->all(), $other->all()];
        $names = array_values(array_unique([...array_keys($ours), ...array_keys($theirs)]));
        $this->table(['', 'Negozio', 'Ripristinato'], array_map(fn (string $name) => [$name, $ours[$name] ?? '-', $theirs[$name] ?? '-'], $names));

        [$ourTables, $theirTables] = [$shop->fingerprints(self::VOLATILE), $other->fingerprints(self::VOLATILE)];
        $different = array_keys(array_diff_assoc($ourTables, $theirTables) + array_diff_assoc($theirTables, $ourTables));

        return $different === [] ? [] : ['Tabelle diverse: '.implode(', ', $different).'. Se intanto si è lavorato è normale.'];
    }

    /**
     * @return list<string>
     */
    private function missingPhotos(ShopNumbers $shop): array
    {
        $missing = count(array_filter($shop->photos(), fn (string $photo) => ! Storage::disk('local')->exists($photo)));

        return $missing === 0 ? [] : ["foto di prodotti che mancano sul disco: {$missing}"];
    }
}
