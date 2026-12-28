<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_home_redirects_to_the_dashboard()
    {
        $response = $this->get(route('home'));

        $response->assertRedirect(route('dashboard'));
    }
}
