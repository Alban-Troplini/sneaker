<?php

namespace Tests\Feature\Users;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function data(string $role = Role::SELLER, array $changes = []): array
    {
        return [
            'name' => 'Giulia',
            'role_id' => Role::named($role)->id,
            'email' => '',
            'password' => '',
            'pin' => '',
            'active' => true,
            ...$changes,
        ];
    }

    public function test_pages_are_displayed_without_secrets()
    {
        $seller = User::factory()->pinOnly()->create();

        $this->get(route('users.index'))->assertInertia(fn (Assert $page) => $page
            ->component('users/index')
            ->has('users', 2)
            ->missing('users.0.password')
            ->missing('users.0.pin_hash'),
        );
        $this->get(route('users.create'))->assertOk();
        $this->get(route('users.edit', $seller))->assertInertia(fn (Assert $page) => $page
            ->where('user.has_pin', true)
            ->where('user.has_password', false)
            ->missing('user.pin_hash'),
        );
    }

    public function test_admin_creates_a_seller_with_only_a_pin()
    {
        $this->post(route('users.store'), $this->data(changes: ['pin' => '482913']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'));

        $seller = User::query()->where('name', 'Giulia')->firstOrFail();

        $this->assertNull($seller->email);
        $this->assertNull($seller->password);
        $this->assertNotSame('482913', $seller->pin_hash);
        $this->assertTrue(Hash::check('482913', (string) $seller->pin_hash));
    }

    public function test_seller_needs_a_pin_and_admin_needs_email_and_password()
    {
        $this->post(route('users.store'), $this->data())->assertSessionHasErrors(['pin']);
        $this->post(route('users.store'), $this->data(Role::ADMIN))->assertSessionHasErrors(['email', 'password']);
        $this->post(route('users.store'), $this->data(changes: ['pin' => '482913', 'password' => 'una-password']))
            ->assertSessionHasErrors(['email']);
        $this->post(route('users.store'), $this->data(changes: ['pin' => '12a4']))->assertSessionHasErrors(['pin']);
        $this->post(route('users.store'), $this->data(changes: ['pin' => '4821']))->assertSessionHasErrors(['pin']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_empty_password_and_pin_are_kept_on_update()
    {
        $seller = User::factory()->withPin('482913')->create();

        $this->put(route('users.update', $seller), $this->data(changes: ['email' => $seller->email]))
            ->assertSessionHasNoErrors();

        $seller->refresh();

        $this->assertSame('Giulia', $seller->name);
        $this->assertTrue(Hash::check('482913', (string) $seller->pin_hash));
        $this->assertTrue(Hash::check('password', (string) $seller->password));
    }

    public function test_seller_promoted_to_admin_needs_email_and_password()
    {
        $seller = User::factory()->pinOnly()->create();

        $this->put(route('users.update', $seller), $this->data(Role::ADMIN))
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertFalse($seller->refresh()->role->isAdmin());
    }

    public function test_deactivated_user_is_logged_out_and_cannot_come_back()
    {
        $seller = User::factory()->withPin()->create();

        $this->put(route('users.update', $seller), $this->data(changes: [
            'email' => $seller->email,
            'active' => false,
        ]))->assertSessionHasNoErrors();

        $this->actingAs($seller->refresh())
            ->get(route('till.show'))
            ->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => $seller->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_cannot_deactivate_or_demote_themselves()
    {
        $this->put(route('users.update', $this->admin), $this->data(changes: [
            'email' => $this->admin->email,
            'pin' => '482913',
            'active' => false,
        ]))->assertSessionHasErrors(['role_id', 'active']);

        $this->admin->refresh();

        $this->assertTrue($this->admin->active);
        $this->assertTrue($this->admin->role->isAdmin());
    }

    public function test_users_cannot_be_deleted()
    {
        $this->delete(route('users.edit', $this->admin))->assertMethodNotAllowed();
        $this->delete('/settings/profile')->assertMethodNotAllowed();
    }
}
