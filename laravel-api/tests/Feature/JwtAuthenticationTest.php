<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class JwtAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'jwt.secret' => str_repeat('test-only-jwt-secret-', 4),
            'jwt.blacklist_enabled' => true,
            'jwt.blacklist_grace_period' => 0,
        ]);
    }

    protected function beforeRefreshingDatabase(): void
    {
        if (
            config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new \RuntimeException('These tests require SQLite :memory:.');
        }
    }

    public function test_valid_credentials_return_a_jwt(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/auth/jwt/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonMissingPath('data.user.password');

        $token = $response->json('data.access_token');

        $this->assertIsString($token);
        $this->assertCount(3, explode('.', $token));
        $this->assertGreaterThan(0, $response->json('data.expires_in'));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/jwt/login', [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])->assertUnauthorized()->assertExactJson([
            'message' => 'Invalid email or password.',
            'status' => 401,
        ]);
    }

    public function test_missing_credentials_return_validation_errors(): void
    {
        $this->postJson('/api/v1/auth/jwt/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_profile_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/jwt/user')
            ->assertUnauthorized();
    }

    public function test_valid_jwt_returns_its_owners_profile(): void
    {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        $this->withToken($token)
            ->getJson('/api/v1/auth/jwt/user')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
            ]);
    }

    public function test_logout_invalidates_the_jwt(): void
    {
        $user = User::factory()->create();
        $token = JWTAuth::fromUser($user);

        $this->withToken($token)
            ->postJson('/api/v1/auth/jwt/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out successfully.');

        Auth::forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/jwt/user')
            ->assertUnauthorized();
    }
}
