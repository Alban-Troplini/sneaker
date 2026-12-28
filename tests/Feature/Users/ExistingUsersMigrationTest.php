<?php

namespace Tests\Feature\Users;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Parte dal database della tappa 0, con utenti già registrati.
 */
class ExistingUsersMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_the_first_registered_user_becomes_admin_and_keeps_the_password()
    {
        // Tutte le migrazioni dalla tappa 1 in poi, comprese quelle delle tappe future.
        $steps = DB::table('migrations')->where('migration', '>=', '2026_12_28_190000')->count();
        $this->artisan('migrate:rollback', ['--step' => $steps])->assertSuccessful();

        foreach (['primo@example.com', 'secondo@example.com'] as $email) {
            DB::table('users')->insert([
                'name' => $email,
                'email' => $email,
                'password' => bcrypt('password'),
            ]);
        }

        $this->artisan('migrate')->assertSuccessful();

        $first = User::query()->where('email', 'primo@example.com')->firstOrFail();
        $second = User::query()->where('email', 'secondo@example.com')->firstOrFail();

        $this->assertTrue($first->role->isAdmin());
        $this->assertTrue($first->active);
        $this->assertFalse($second->role->isAdmin());
        $this->assertFalse(Schema::hasTable('passkeys'));
        $this->assertFalse(Schema::hasColumn('users', 'email_verified_at'));
        $this->assertFalse(Schema::hasColumn('users', 'two_factor_secret'));

        $this->post(route('login.store'), ['email' => 'primo@example.com', 'password' => 'password']);
        $this->assertAuthenticatedAs($first);
        $this->get(route('home'))->assertRedirect(route('dashboard'));
    }
}
