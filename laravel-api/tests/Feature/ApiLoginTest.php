<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class ApiLoginTest extends TestCase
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

    public function test_valid_credentials_issue_a_limited_expiring_token(): void
    {
        $this->travelTo(now()->startOfSecond());

        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Login successful.')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        $this->assertSame([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ], $response->json('data.user'));

        $token = PersonalAccessToken::findToken(
            $response->json('data.token')
        );

        $this->assertNotNull($token);
        $this->assertTrue($token->tokenable->is($user));
        $this->assertSame(['profile:read'], $token->abilities);
        $this->assertTrue($token->expires_at->equalTo(now()->addHours(8)));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_wrong_password_does_not_issue_a_token(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnauthorized()->assertExactJson([
            'message' => 'Invalid email or password.',
            'status' => 401,
        ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_unknown_email_returns_the_same_credentials_error(): void
    {
        $this->postJson('/api/v1/login', [
            'email' => 'missing@example.com',
            'password' => 'password',
        ])->assertUnauthorized()->assertExactJson([
            'message' => 'Invalid email or password.',
            'status' => 401,
        ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_missing_credentials_return_validation_errors(): void
    {
        $this->postJson('/api/v1/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_invalid_email_returns_a_validation_error(): void
    {
        $this->postJson('/api/v1/login', [
            'email' => 'not-an-email',
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_sixth_login_attempt_is_rate_limited(): void
    {
        $this->freezeTime();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/login', [
                'email' => 'missing@example.com',
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/login', [
            'email' => 'missing@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429)->assertHeader('Retry-After');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_editor_login_receives_article_management_permissions(): void
    {
        $editor = User::factory()->create();
        $editor->can_manage_articles = true;
        $editor->save();

        $response = $this->postJson('/api/v1/login', [
            'email' => $editor->email,
            'password' => 'password',
        ]);

        $response->assertOk();

        $token = PersonalAccessToken::findToken(
            $response->json('data.token')
        );

        $this->assertNotNull($token);
        $this->assertSame([
            'profile:read',
            'articles:write',
            'articles:publish',
        ], $token->abilities);
    }
}
