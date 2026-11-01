<?php

namespace Tests\Feature;

use App\Models\KnowledgeArticle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiErrorResponseTest extends TestCase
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

    public function test_missing_authentication_uses_the_standard_error_format(): void
    {
        $this->getJson('/api/v1/user')
            ->assertUnauthorized()
            ->assertJsonPath('errors.0.status', 401)
            ->assertJsonStructure([
                'errors' => [
                    ['status', 'message', 'source'],
                ],
            ]);
    }

    public function test_unknown_route_returns_a_route_error(): void
    {
        $this->getJson('/api/v1/route-that-does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('errors.0.status', 404)
            ->assertJsonPath('errors.0.source', 'Route');
    }

    public function test_missing_article_identifies_the_model(): void
    {
        $this->getJson('/api/v1/knowledge-articles/999')
            ->assertNotFound()
            ->assertJsonPath('errors.0.status', 404)
            ->assertJsonPath('errors.0.source', KnowledgeArticle::class);
    }

    public function test_forbidden_response_uses_the_standard_error_format(): void
    {
        Route::get('/api/_test/forbidden', function () {
            abort(403);
        });

        $this->getJson('/api/_test/forbidden')
            ->assertForbidden()
            ->assertJsonPath('errors.0.status', 403)
            ->assertJsonPath('errors.0.message', 'Forbidden');
    }

    public function test_wrong_method_preserves_the_allow_header(): void
    {
        $this->deleteJson('/api/status')
            ->assertStatus(405)
            ->assertHeader('Allow')
            ->assertJsonPath('errors.0.status', 405);
    }

    public function test_validation_errors_include_field_sources(): void
    {
        $this->postJson('/api/v1/login', [])
            ->assertApiValidationErrors(['email', 'password'])
            ->assertJsonCount(2, 'errors')
            ->assertJsonPath('errors.0.status', 422)
            ->assertJsonPath('errors.0.source', 'email')
            ->assertJsonPath(
                'errors.0.message',
                'The email field is required.',
            );
    }

    public function test_server_errors_hide_exception_details_when_debug_is_disabled(): void
    {
        config(['app.debug' => false]);

        Route::get('/api/_test/server-error', function () {
            throw new \RuntimeException('Sensitive internal information');
        });

        $this->getJson('/api/_test/server-error')
            ->assertStatus(500)
            ->assertExactJson([
                'errors' => [
                    [
                        'status' => 500,
                        'message' => 'An unexpected server error occurred.',
                        'source' => '',
                    ],
                ],
            ]);
    }

    public function test_rate_limit_error_preserves_retry_after_header(): void
    {
        Route::get('/api/_test/rate-limit', function () {
            return response()->json(['ok' => true]);
        })->middleware('throttle:1,1');

        $this->getJson('/api/_test/rate-limit')->assertOk();

        $this->getJson('/api/_test/rate-limit')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('errors.0.status', 429);
    }
}
