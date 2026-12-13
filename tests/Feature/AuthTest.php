<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_returns_a_user_and_a_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'David',
            'email' => 'david@example.com',
            'password' => 'secret123',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('user.email', 'david@example.com');
        $response->assertJsonMissingPath('user.password'); // hidden on the model
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_register_needs_a_unique_email(): void
    {
        User::factory()->create(['email' => 'david@example.com']);

        $response = $this->postJson('/api/register', [
            'name' => 'David',
            'email' => 'david@example.com',
            'password' => 'secret123',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('email');
    }

    public function test_login_with_the_right_password_returns_a_token(): void
    {
        User::factory()->create(['email' => 'david@example.com', 'password' => 'secret123']);

        $response = $this->postJson('/api/login', ['email' => 'david@example.com', 'password' => 'secret123']);

        $response->assertStatus(200);
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_login_with_a_wrong_password_fails(): void
    {
        User::factory()->create(['email' => 'david@example.com', 'password' => 'secret123']);

        $response = $this->postJson('/api/login', ['email' => 'david@example.com', 'password' => 'wrong']);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('email');
    }

    public function test_the_token_works_until_logout(): void
    {
        User::factory()->create(['email' => 'david@example.com', 'password' => 'secret123']);
        $token = $this->postJson('/api/login', ['email' => 'david@example.com', 'password' => 'secret123'])->json('token');

        $this->withToken($token)->getJson('/api/me')->assertStatus(200)->assertJsonPath('email', 'david@example.com');
        $this->withToken($token)->postJson('/api/logout')->assertStatus(200);

        $this->app['auth']->forgetGuards(); // otherwise the test keeps the user from the previous request
        $this->withToken($token)->getJson('/api/me')->assertStatus(401);
    }

    public function test_guests_get_401_even_without_an_accept_json_header(): void
    {
        $response = $this->get('/api/me'); // plain get, not getJson

        $response->assertStatus(401);
    }
}
