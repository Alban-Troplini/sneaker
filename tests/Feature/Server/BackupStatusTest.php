<?php

namespace Tests\Feature\Server;

use App\Models\User;
use App\Services\BackupService;
use App\Support\Server\BackupStatus;
use App\Support\Server\EnvFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesServerFolders;
use Tests\TestCase;

class BackupStatusTest extends TestCase
{
    use RefreshDatabase, UsesServerFolders;

    private function problems(): array
    {
        return app(BackupStatus::class)->problems();
    }

    public function test_nothing_is_said_while_developing_but_a_server_without_backups_is_a_problem()
    {
        $this->assertSame([], $this->problems());

        $this->app->detectEnvironment(fn () => 'production');
        $this->assertSame(['Non c\'è ancora nessun backup riuscito.'], $this->problems());
    }

    public function test_the_dashboard_tells_only_who_can_fix_it()
    {
        app(BackupStatus::class)->write(['error' => 'Disco pieno.']);

        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('backup_problems', ['L\'ultimo backup non è riuscito. Disco pieno.', 'Non c\'è ancora nessun backup riuscito.']));
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertForbidden();
    }

    public function test_a_weekend_is_normal_and_three_days_are_not()
    {
        $this->travelTo('2027-01-09 20:45:00');
        app(BackupStatus::class)->write(['succeeded_at' => now()->toIso8601String(), 'copied_at' => now()->toIso8601String()]);

        $this->travelTo('2027-01-11 08:00:00');
        $this->assertSame([], $this->problems());

        $this->travelTo('2027-01-12 08:00:00');
        $this->assertSame([
            'L\'ultimo backup riuscito è del 09/01/2027 alle 20:45.',
            'L\'ultima copia sul disco esterno è del 09/01/2027.',
        ], $this->problems());
    }

    public function test_a_missing_outside_copy_is_told_apart()
    {
        app(BackupStatus::class)->write(['succeeded_at' => now()->toIso8601String(), 'copy_error' => 'Il disco non è collegato.']);
        $this->assertSame(['Nessun backup è ancora arrivato sul disco esterno. Il disco non è collegato.'], $this->problems());

        config(['shop.backup.copies' => []]);
        $this->assertSame(['I backup restano solo sul server: manca la copia su un altro disco.'], $this->problems());
    }

    public function test_old_backups_are_thinned_but_the_newest_always_stays()
    {
        $this->travelTo('2027-12-15 21:00:00');
        $folder = $this->server.'/backup';

        foreach (range(0, 480) as $days) {
            foreach (['133000', '204500'] as $time) {
                touch("{$folder}/sneaker_".now()->subDays($days)->format('Ymd')."_{$time}.zip");
            }
        }

        touch($folder.'/altro.zip');
        $backups = app(BackupService::class);
        $backups->prune($folder);
        $left = array_map(fn ($moment) => $moment->format('Y-m-d H:i'), array_values($backups->list($folder)));

        // Due al giorno per 30 giorni, poi l'ultimo di ogni mese per un anno.
        $recent = array_filter($left, fn (string $moment) => $moment > '2027-11-15 21:00');
        $this->assertCount(60, $recent);
        $this->assertSame([
            '2027-10-31 20:45', '2027-09-30 20:45', '2027-08-31 20:45', '2027-07-31 20:45', '2027-06-30 20:45', '2027-05-31 20:45',
            '2027-04-30 20:45', '2027-03-31 20:45', '2027-02-28 20:45', '2027-01-31 20:45', '2026-12-31 20:45',
        ], array_values(array_diff($left, $recent)));
        $this->assertFileExists($folder.'/altro.zip');

        $this->travelTo('2032-01-01 08:00:00');
        $backups->prune($folder);
        $this->assertCount(1, $backups->list($folder));
    }

    public function test_the_env_file_changes_only_the_asked_values()
    {
        $env = new EnvFile;
        $env->set(['DB_DATABASE' => 'sneaker_2', 'NUOVO' => 'con "virgolette" e $dollaro']);

        $this->assertSame("APP_NAME=Sneaker\nAPP_KEY=base64:di-prova=\nDB_DATABASE=sneaker_2\nALTRO=\"resta com'è\"\nNUOVO=\"con \\\"virgolette\\\" e \\\$dollaro\"\n", $env->content());
        $this->assertSame('con "virgolette" e $dollaro', $env->get('NUOVO'));
        $this->assertSame('', $env->get('MANCA'));
    }
}
