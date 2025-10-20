<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class RegistrationTest extends TestCase
{
    public function test_registration_screen_is_disabled(): void
    {
        // Registration is disabled in this app, should return 404
        $response = $this->get('/register');

        $response->assertStatus(404);
    }

    public function test_registration_endpoint_is_disabled(): void
    {
        // Registration POST endpoint should also be disabled
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertStatus(404);
    }
}
