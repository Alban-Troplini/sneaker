<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_cannot_open_admin_pages()
    {
        $seller = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($seller);

        foreach ([route('dashboard'), route('users.index'), route('users.create'), route('users.edit', $other)] as $url) {
            $this->get($url)
                ->assertForbidden()
                ->assertInertia(fn (Assert $page) => $page->component('forbidden'));
        }

        $this->post(route('users.store'), ['name' => 'Intruso'])->assertForbidden();
        $this->put(route('users.update', $seller), ['role_id' => Role::named(Role::ADMIN)->id])->assertForbidden();

        $this->assertFalse($seller->refresh()->role->isAdmin());
        $this->assertDatabaseCount('users', 2);
    }

    public function test_guests_cannot_open_admin_pages()
    {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    public function test_roles_have_the_permissions_of_the_specifications()
    {
        $admin = User::factory()->admin()->create();
        $seller = User::factory()->create();

        $sellerPermissions = [
            Permission::Sell,
            Permission::IssueDocuments,
            Permission::ViewStock,
            Permission::TransferStock,
            Permission::HandleReturns,
        ];

        foreach (Permission::cases() as $permission) {
            $this->assertTrue($admin->can($permission->value), "admin: {$permission->value}");
            $this->assertSame(
                in_array($permission, $sellerPermissions, true),
                $seller->can($permission->value),
                "venditore: {$permission->value}",
            );
        }
    }

    public function test_a_permission_can_be_given_to_the_role_without_changing_the_app()
    {
        $role = Role::named(Role::SELLER);
        $role->update(['permissions' => [...$role->permissions, Permission::ManageSettings->value]]);

        $this->actingAs(User::factory()->create())
            ->get(route('users.index'))
            ->assertOk();
    }

    public function test_secrets_are_not_sent_to_the_browser()
    {
        $this->actingAs(User::factory()->withPin()->create())
            ->get(route('till.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('auth.user.permissions', 5)
                ->missing('auth.user.password')
                ->missing('auth.user.pin_hash'),
            );
    }
}
