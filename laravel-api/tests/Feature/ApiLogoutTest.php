<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiLogoutTest extends TestCase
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

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $currentToken = $user->createToken('current-device');
        $otherToken = $user->createToken('other-device');

        $this->withToken($currentToken->plainTextToken)
            ->postJson('/api/v1/logout')
            ->assertOk()
            ->assertExactJson([
                'data' => null,
                'message' => 'Logged out successfully.',
                'status' => 200,
            ]);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $currentToken->accessToken->id,
        ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $otherToken->accessToken->id,
        ]);
    }

    public function test_logout_rejects_missing_token(): void
    {
        $this->postJson('/api/v1/logout')
            ->assertUnauthorized();
    }

    public function test_logout_rejects_invalid_token_without_deleting_tokens(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('existing-device');

        $this->withToken('invalid-token')
            ->postJson('/api/v1/logout')
            ->assertUnauthorized();

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
    }

    public function test_revoked_token_cannot_access_user_endpoint(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('revoked-device');
        $token->accessToken->delete();

        $this->withToken($token->plainTextToken)
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_expired_token_cannot_authorize_logout(): void
    {
        $user = User::factory()->create();

        $expiredToken = $user->createToken(
            'expired-device',
            ['profile:read'],
            now()->subMinute(),
        );

        $activeToken = $user->createToken('active-device', ['profile:read']);

        $this->withToken($expiredToken->plainTextToken)
            ->postJson('/api/v1/logout')
            ->assertUnauthorized();

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $activeToken->accessToken->id,
        ]);
    }
}
