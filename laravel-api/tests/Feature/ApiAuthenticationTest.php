<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (
            config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new \RuntimeException('These tests require SQLite :memory:.');
        }
    }

    public function test_user_endpoint_rejects_missing_token(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_user_endpoint_rejects_invalid_token(): void
    {
        $this->withToken('invalid-token')
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_valid_token_returns_its_owner_without_password_fields(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api-test', ['profile:read']);

        $response = $this->withToken($token->plainTextToken)
            ->getJson('/api/user');

        $response->assertOk();
        $response->assertJsonPath('id', $user->id);
        $response->assertJsonPath('email', $user->email);
        $response->assertJsonMissingPath('password');
        $response->assertJsonMissingPath('remember_token');
        $response->assertExactJson(['id' => $user->id,
            'name' => $user->name,
            'email' => $user->email, ]);
    }

    public function test_v1_user_endpoint_rejects_missing_token(): void
    {
        $this->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_v1_user_endpoint_returns_only_the_token_owners_profile(): void
    {
        User::factory()->create();
        $user = User::factory()->create();
        $token = $user->createToken('profile-test', ['profile:read']);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
            ]);
    }

    public function test_v1_user_endpoint_rejects_token_without_profile_read(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('restricted-device', ['other:read']);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/user')
            ->assertForbidden();
    }

    public function test_expired_token_cannot_access_the_versioned_profile(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken(
            'expired-profile',
            ['profile:read'],
            now()->subMinute(),
        );

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/user')
            ->assertUnauthorized();
    }
}
