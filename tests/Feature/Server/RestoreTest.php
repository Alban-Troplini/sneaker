<?php

namespace Tests\Feature\Server;

use App\Enums\LocationType;
use App\Exceptions\ServerProblem;
use App\Models\Location;
use App\Models\Register;
use App\Models\Sale;
use App\Models\User;
use App\Services\BackupService;
use App\Services\ShopOpeningService;
use App\Support\Server\BackupStatus;
use App\Support\Server\EnvFile;
use App\Support\Server\MysqlTools;
use App\Support\Server\ShopNumbers;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\LivesADay;
use Tests\Concerns\UsesServerFolders;
use Tests\TestCase;
use ZipArchive;

/**
 * Backup, ripristino e apertura con i programmi veri di MySQL. Con SQLite non
 * hanno senso: si provano con `DB_CONNECTION=mysql php artisan test`.
 */
class RestoreTest extends TestCase
{
    use DatabaseMigrations, LivesADay, UsesServerFolders;

    protected function setUp(): void
    {
        if (($_SERVER['DB_CONNECTION'] ?? $_ENV['DB_CONNECTION'] ?? 'sqlite') !== 'mysql') {
            $this->markTestSkipped('Serve MySQL.');
        }

        parent::setUp();

        // Un ripristino di prova non deve restare sul server.
        $this->beforeApplicationDestroyed(function (): void {
            foreach (DB::select("select schema_name as name from information_schema.schemata where schema_name regexp '^sneaker_[0-9]{8}_[0-9]{6}$'") as $row) {
                DB::statement("drop database `{$row->name}`");
            }
        });
    }

    private function rootPassword(): string
    {
        return (string) config('database.connections.mysql.password');
    }

    private function backup(): string
    {
        $this->artisan('app:backup')->assertSuccessful();

        return (string) array_key_first(app(BackupService::class)->list($this->server.'/backup'));
    }

    /** Il criterio di fine della tappa 16. */
    public function test_a_day_comes_back_identical_from_its_backup_in_an_empty_database()
    {
        $this->liveADay();
        $this->assertTheDayAddsUp();
        $file = $this->backup();
        $this->assertFileEquals($file, $this->server.'/chiavetta/'.basename($file));
        $this->assertDirectoryDoesNotExist($this->server.'/storage/app/backup-in-corso');

        $this->artisan('app:restore', ['file' => $file])
            ->expectsQuestion('Password di root di MySQL', $this->rootPassword())
            ->expectsOutputToContain('I numeri sono gli stessi.')
            ->expectsOutputToContain('Giacenze, pagamenti, numerazione delle fatture e foto tornano.')
            ->expectsQuestion('Scrivi sneaker_20270111_204500 per usarlo, oppure premi Invio', '')
            ->assertSuccessful();

        // Il negozio non è cambiato, e ogni tabella del ripristino è uguale cella per cella.
        $this->assertSame('sneaker_test', (new EnvFile)->get('DB_DATABASE'));
        $this->artisan('app:check-data', ['database' => 'sneaker_20270111_204500'])
            ->expectsQuestion('Password di root di MySQL', $this->rootPassword())
            ->expectsOutputToContain('I due database sono identici.')
            ->assertSuccessful();

        // E il confronto si accorge di una sola cella diversa.
        DB::table('sale_lines')->limit(1)->update(['unit_cost' => '39.9999']);
        $this->artisan('app:check-data', ['database' => 'sneaker_20270111_204500'])
            ->expectsQuestion('Password di root di MySQL', $this->rootPassword())
            ->expectsOutputToContain('Tabelle diverse: sale_lines')
            ->assertFailed();
    }

    public function test_the_shop_uses_the_restored_data_only_after_typing_its_name()
    {
        $this->liveADay();
        $photo = $this->shoe->image_path;
        $file = $this->backup();

        // Dopo il backup il server si rompe: niente foto e chiave nuova.
        File::delete($this->server.'/storage/app/private/'.$photo);
        (new EnvFile)->set(['APP_KEY' => 'base64:unaltra=']);

        $this->travelTo('2027-01-12 09:00:00');
        $this->artisan('app:restore', ['file' => $file])
            ->expectsQuestion('Password di root di MySQL', $this->rootPassword())
            ->expectsQuestion('Scrivi sneaker_20270112_090000 per usarlo, oppure premi Invio', 'sneaker_20270112_090000')
            ->assertSuccessful();

        $env = new EnvFile;
        $this->assertSame('sneaker_20270112_090000', $env->get('DB_DATABASE'));
        $this->assertSame('base64:di-prova=', $env->get('APP_KEY'));
        $this->assertFileExists($this->server.'/storage/app/private/'.$photo);

        // Quello di prima c'è ancora, e ne è stato fatto un altro backup.
        $this->assertSame(6, Sale::query()->count());
        $this->assertCount(2, app(BackupService::class)->list($this->server.'/backup'));
    }

    public function test_a_database_with_data_is_never_overwritten()
    {
        User::factory()->create();
        $file = $this->backup();
        $mysql = app(MysqlTools::class);
        $root = $mysql->connectAsRoot($this->rootPassword(), null);

        try {
            $mysql->createEmpty($root, 'sneaker_test');
            $this->fail('Doveva rifiutarsi.');
        } catch (ServerProblem $problem) {
            $this->assertStringContainsString('contiene già dei dati', $problem->getMessage());
        }

        // Anche a mano, il file non cancella e non copre niente.
        $zip = app(BackupService::class)->open($file, self::BACKUP_PASSWORD);
        $sql = (string) $zip->getFromName(BackupService::DATABASE);
        $this->assertStringNotContainsStringIgnoringCase('drop table', $sql);
        File::put($this->server.'/copia.sql', $sql);
        $this->expectException(ServerProblem::class);
        $mysql->import('mysql', $this->server.'/copia.sql');
    }

    public function test_a_wrong_password_a_broken_file_and_a_missing_disk_are_explained()
    {
        $file = $this->backup();
        $backups = app(BackupService::class);

        $plain = new ZipArchive;
        $plain->open($file);
        $this->assertFalse($plain->getFromName(BackupService::ENVIRONMENT));
        $plain->close();

        try {
            $backups->open($file, 'sbagliata');
            $this->fail('Doveva rifiutarsi.');
        } catch (ServerProblem $problem) {
            $this->assertSame('La password del backup non è giusta.', $problem->getMessage());
        }

        // Un disco che si guasta cambia qualche byte in mezzo al file.
        $bytes = (string) file_get_contents($file);
        $middle = (int) strpos($bytes, BackupService::DATABASE) + 2000;
        file_put_contents($file, substr_replace($bytes, str_repeat('x', 50), $middle, 50));

        try {
            $backups->verify($backups->open($file, self::BACKUP_PASSWORD));
            $this->fail('Doveva rifiutarsi.');
        } catch (ServerProblem $problem) {
            $this->assertStringContainsString('rovinato', $problem->getMessage());
        }

        // Senza chiavetta il backup riesce lo stesso, ma si dice.
        $this->travel(1)->minutes();
        File::deleteDirectory($this->server.'/chiavetta');
        $this->artisan('app:backup')->expectsOutputToContain('non è collegato')->assertSuccessful();

        // MySQL spento, e poi mysqldump che manca: il backup fallisce e la dashboard lo sa.
        $port = config('database.connections.mysql.port');
        config(['database.connections.mysql.port' => 1]);
        DB::purge('mysql');
        $this->artisan('app:backup')->expectsOutputToContain('MySQL non risponde')->assertFailed();
        config(['database.connections.mysql.port' => $port]);
        DB::purge('mysql');

        config(['shop.mysql_bin' => $this->server]);
        $this->artisan('app:backup')->assertFailed();
        $this->assertStringContainsString('L\'ultimo backup non è riuscito', implode(' ', app(BackupStatus::class)->problems()));
    }

    public function test_every_table_has_a_place_when_the_shop_opens()
    {
        $tables = array_column(Schema::getTables(DB::getDatabaseName()), 'name');
        $known = [...ShopOpeningService::KEPT, ...ShopOpeningService::CATALOG, ...ShopOpeningService::CLEARED];

        $this->assertSame([], array_diff($tables, $known), 'Una tabella nuova va messa in ShopOpeningService.');
        $this->assertSame([], array_diff($known, $tables));
    }

    public function test_the_shop_opens_once_and_numbers_start_from_one()
    {
        $this->liveADay();
        $trial = User::factory()->create(['name' => 'Prova']);
        $open = fn () => $this->artisan('app:open-shop');

        $answer = fn ($command, string $phrase) => $command
            ->expectsConfirmation('Prodotti, categorie, marche, fornitori e voti sono già quelli veri e vuoi tenerli?', 'yes')
            ->expectsConfirmation('Utente Titolare (admin): è una persona vera?', 'yes')
            ->expectsConfirmation('Utente Giulia (venditore): è una persona vera?', 'yes')
            ->expectsConfirmation('Utente Promotore (admin): è una persona vera?', 'no')
            ->expectsConfirmation('Utente Prova (venditore): è una persona vera?', 'no')
            ->expectsQuestion('Scrivi ELIMINA LE PROVE per confermare', $phrase);

        $answer($open(), 'sì')->assertSuccessful();
        $this->assertSame(6, Sale::query()->count());

        $answer($open(), 'ELIMINA LE PROVE')
            ->expectsQuestion('Password di root di MySQL', $this->rootPassword())
            ->assertSuccessful();

        $numbers = (new ShopNumbers(DB::connection()))->all();
        $this->assertSame(['0, 0,00 €', '0', '0', '1', '3'], [$numbers['Vendite'], $numbers['Fatture'], $numbers['Pezzi in giacenza'], $numbers['Prodotti'], $numbers['Taglie e colori']]);
        $this->assertDatabaseMissing('users', ['id' => $trial->id]);
        $this->assertSame(8990, $this->priceNow($this->variants[0]));
        $this->assertSame(1, DB::table('price_history')->count());
        $this->assertCount(1, app(BackupService::class)->list($this->server.'/backup'));

        // La prima vendita vera.
        $this->travelTo('2027-01-18 09:00:00');
        $register = Register::query()->firstOrFail();
        $this->actingAs($this->boss);
        $this->openTill($register, $this->boss);
        $this->addStock($this->variants[0], Location::ofType(LocationType::Shop), 5);
        $this->fill($register, $this->variants[0]);
        $invoice = $this->invoiceCart($register);
        $this->assertSame(['S00000001', 1], [$invoice->sale->code, $invoice->number]);

        // Da ora non si può più.
        $open()->expectsOutputToContain('già aperto')->assertFailed();
        $this->assertSame(1, Sale::query()->count());
        $this->expectException(ServerProblem::class);
        app(ShopOpeningService::class)->open(app(MysqlTools::class)->connectAsRoot($this->rootPassword(), 'sneaker_test'), true, []);
    }
}
