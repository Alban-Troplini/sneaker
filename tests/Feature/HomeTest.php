<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login()
    {
        $this->get(route('home'))->assertRedirect(route('login'));
    }

    public function test_admin_starts_from_the_dashboard()
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('home'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_seller_starts_from_their_own_page()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertRedirect(route('start'));
    }
}
