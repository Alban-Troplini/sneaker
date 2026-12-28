<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_uses_italian_and_the_rome_timezone()
    {
        $this->assertSame('it', app()->getLocale());
        $this->assertSame('Europe/Rome', config('app.timezone'));
    }

    public function test_validation_errors_are_in_italian()
    {
        $this->post(route('login.store'), [])
            ->assertSessionHasErrors(['email' => 'Il campo email è obbligatorio.']);
    }

    public function test_component_gallery_is_available_in_development()
    {
        $this->get(route('components'))->assertOk();
    }
}
