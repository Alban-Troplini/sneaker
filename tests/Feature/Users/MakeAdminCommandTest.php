<?php

namespace Tests\Feature\Users;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_admin()
    {
        $this->artisan('app:admin', ['email' => 'Capo@Example.com'])
            ->expectsQuestion('Nome', 'Capo')
            ->expectsQuestion('Password', 'una-password')
            ->assertSuccessful();

        $user = User::query()->where('email', 'capo@example.com')->firstOrFail();

        $this->assertTrue($user->role->isAdmin());
        $this->assertTrue(Hash::check('una-password', (string) $user->password));
    }

    public function test_it_promotes_and_reactivates_an_existing_user()
    {
        $user = User::factory()->inactive()->create();

        $this->artisan('app:admin', ['email' => $user->email])->assertSuccessful();

        $user->refresh();

        $this->assertTrue($user->active);
        $this->assertTrue($user->role->isAdmin());
    }

    public function test_a_lost_password_is_replaced_only_when_asked()
    {
        $user = User::factory()->admin()->create();

        $this->artisan('app:admin', ['email' => $user->email, '--password' => true])
            ->expectsQuestion('Password', 'una-password-nuova')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('una-password-nuova', (string) $user->refresh()->password));
    }

    public function test_it_rejects_an_invalid_email()
    {
        $this->artisan('app:admin', ['email' => 'capo'])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
