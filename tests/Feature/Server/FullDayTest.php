<?php

namespace Tests\Feature\Server;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LivesADay;
use Tests\Concerns\UsesServerFolders;
use Tests\TestCase;

class FullDayTest extends TestCase
{
    use LivesADay, RefreshDatabase, UsesServerFolders;

    /** Metà del criterio di fine della tappa 16. */
    public function test_a_whole_day_adds_up_from_opening_to_closing()
    {
        $this->liveADay();
        $this->assertTheDayAddsUp();
        $this->get(route('reports.index'))->assertOk();
        $this->artisan('app:check-data')->expectsOutputToContain('Tutti i conti tornano.')->assertSuccessful();
    }
}
