<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_redirects_guest_to_login_and_renders_login_page(): void
    {
        $response = $this->get('/');
        $response->assertRedirect('/login');

        $this->get('/login')->assertStatus(200);
    }
}
