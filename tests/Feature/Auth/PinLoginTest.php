<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Till\TillController;
use App\Models\Register;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PinLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_pin_screen_lists_only_active_users_with_a_pin()
    {
        $seller = User::factory()->pinOnly()->create();
        User::factory()->withPin()->inactive()->create();
        User::factory()->create();

        $this->get(route('pin.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/pin')
                ->where('users', [['id' => $seller->id, 'name' => $seller->name, 'language' => 'it']]),
            );
    }

    public function test_seller_enters_with_the_pin()
    {
        $seller = User::factory()->pinOnly('4821')->create();

        $this->post(route('pin.store'), ['user_id' => $seller->id, 'pin' => '4821'])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($seller);
        $this->get(route('home'))->assertRedirect(route('till.show'));
        $this->get(route('till.show'))->assertOk();
    }

    public function test_wrong_pin_or_another_users_pin_is_rejected()
    {
        $seller = User::factory()->pinOnly('4821')->create();
        User::factory()->pinOnly('9999')->create();

        foreach (['0000', '9999'] as $pin) {
            $this->post(route('pin.store'), ['user_id' => $seller->id, 'pin' => $pin])
                ->assertSessionHasErrors(['pin' => 'Il PIN non è corretto.']);
        }

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_enter_with_the_pin()
    {
        $seller = User::factory()->pinOnly('4821')->inactive()->create();

        $this->post(route('pin.store'), ['user_id' => $seller->id, 'pin' => '4821'])
            ->assertSessionHasErrors('pin');

        $this->assertGuest();
    }

    public function test_pin_is_blocked_after_five_wrong_attempts_from_any_device()
    {
        $seller = User::factory()->pinOnly('4821')->create();

        foreach (range(1, 5) as $device) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.168.1.{$device}"])
                ->post(route('pin.store'), ['user_id' => $seller->id, 'pin' => '0000']);
        }

        $this->post(route('pin.store'), ['user_id' => $seller->id, 'pin' => '4821'])
            ->assertSessionHasErrors('pin');
        $this->assertGuest();

        $this->travel(61)->seconds();

        $this->post(route('pin.store'), ['user_id' => $seller->id, 'pin' => '4821']);
        $this->assertAuthenticatedAs($seller);
    }

    public function test_each_block_lasts_longer_and_a_new_pin_removes_it()
    {
        $seller = User::factory()->pinOnly('4821')->create();
        $try = fn (string $pin) => $this->post(route('pin.store'), ['user_id' => $seller->id, 'pin' => $pin]);

        foreach ([60, 300, 900, 900] as $seconds) {
            foreach (range(1, 5) as $attempt) {
                $try('0000')->assertSessionHasErrors(['pin' => 'Il PIN non è corretto.']);
            }

            $this->travel($seconds - 2)->seconds();
            $try('4821')->assertSessionHasErrors('pin');
            $this->assertGuest();
            $this->travel(3)->seconds();
        }

        foreach (range(1, 5) as $attempt) {
            $try('0000');
        }

        $this->actingAs(User::factory()->admin()->create())->put(route('users.update', $seller), [
            'name' => $seller->name, 'role_id' => $seller->role_id, 'email' => '', 'password' => '', 'pin' => '736251', 'active' => true,
        ])->assertSessionHasNoErrors();
        $this->post(route('pin.change'));
        $try('736251');
        $this->assertAuthenticatedAs($seller);
    }

    public function test_the_password_confirmed_at_the_till_expires_after_a_quarter_of_an_hour_of_inactivity()
    {
        $admin = User::factory()->admin()->withPin('4821')->create();
        $this->post(route('pin.store'), ['user_id' => $admin->id, 'pin' => '4821']);
        $this->post(route('password.confirm.store'), ['password' => 'password']);
        $this->get(route('users.index'))->assertOk();

        // Chi lavora non viene interrotto; dopo un quarto d'ora fermo sì.
        $this->travel(10)->minutes();
        $this->get(route('users.index'))->assertOk();
        $this->travel(10)->minutes();
        $this->get(route('users.index'))->assertOk();
        $this->travel(16)->minutes();
        $this->get(route('users.index'))->assertRedirect(route('password.confirm'));
    }

    public function test_admin_who_entered_with_the_pin_must_confirm_the_password()
    {
        $admin = User::factory()->admin()->withPin('4821')->create();

        $this->post(route('pin.store'), ['user_id' => $admin->id, 'pin' => '4821']);

        foreach (['dashboard', 'users.index', 'profile.edit', 'security.edit'] as $route) {
            $this->get(route($route))->assertRedirect(route('password.confirm'));
        }

        $this->post(route('password.confirm.store'), ['password' => 'password']);

        $this->get(route('users.index'))->assertOk();
    }

    public function test_user_without_password_cannot_open_profile_and_security()
    {
        $seller = User::factory()->pinOnly('4821')->create();

        $this->post(route('pin.store'), ['user_id' => $seller->id, 'pin' => '4821']);

        $this->get(route('profile.edit'))->assertForbidden();
        $this->get(route('security.edit'))->assertForbidden();
        $this->get(route('appearance.edit'))->assertOk();
    }

    public function test_changing_person_closes_the_session()
    {
        $this->actingAs(User::factory()->create())
            ->post(route('pin.change'))
            ->assertRedirect(route('pin.show'));

        $this->assertGuest();
    }

    public function test_the_register_is_chosen_with_the_pin()
    {
        $seller = User::factory()->pinOnly('4821')->create();
        [$one, $two] = Register::query()->orderBy('id')->get()->all();
        $data = ['user_id' => $seller->id, 'pin' => '4821'];

        $this->get(route('pin.show'))->assertInertia(fn (Assert $page) => $page
            ->where('registers', [['id' => $one->id, 'name' => 'Cassa 1'], ['id' => $two->id, 'name' => 'Cassa 2']])
            ->where('register_id', null));
        $this->post(route('pin.store'), [...$data, 'register_id' => $two->id])
            ->assertRedirect(route('home'))
            ->assertCookie(TillController::COOKIE, (string) $two->id);

        $this->withCookie(TillController::COOKIE, (string) $two->id);
        $this->get(route('till.show'))->assertInertia(fn (Assert $page) => $page->where('register.name', 'Cassa 2'));
        $this->post(route('pin.change'));
        $this->get(route('pin.show'))->assertInertia(fn (Assert $page) => $page->where('register_id', $two->id));

        // Senza scelta si entra lo stesso; una cassa disattivata va cambiata.
        $this->post(route('pin.store'), [...$data, 'register_id' => null])->assertRedirect(route('home'));
        $this->post(route('pin.change'));
        $two->update(['active' => false]);
        $this->post(route('pin.store'), [...$data, 'register_id' => $two->id])->assertSessionHasErrors('register_id');
        $this->assertGuest();
    }
}
