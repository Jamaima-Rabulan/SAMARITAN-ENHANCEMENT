<?php

namespace Tests\Feature;

use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementTest extends TestCase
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

    /**
     * @param  array<int, string>  $abilities
     */
    private function signInManager(array $abilities): User
    {
        $manager = User::factory()->create(['is_manager' => true]);

        Sanctum::actingAs($manager, $abilities);

        return $manager;
    }

    public function test_guest_cannot_list_users(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();
    }

    public function test_regular_user_cannot_list_users_even_with_read_ability(): void
    {
        Sanctum::actingAs(
            User::factory()->create(),
            ['user:read'],
        );

        $this->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_manager_without_create_ability_cannot_create_users(): void
    {
        $this->signInManager(['user:read']);

        $this->postJson('/api/v1/users', [])->assertForbidden();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_manager_can_create_user_with_a_hashed_password(): void
    {
        $this->signInManager(['user:create']);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'New Editor',
            'email' => 'new-editor@example.com',
            'password' => 'Example-password-123!',
            'is_manager' => false,
            'can_manage_articles' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.is_manager', false)
            ->assertJsonPath('data.can_manage_articles', true)
            ->assertJsonMissingPath('data.password');

        $created = User::findOrFail($response->json('data.id'));

        $this->assertTrue(
            Hash::check('Example-password-123!', $created->password)
        );
    }

    public function test_patch_changes_name_without_revoking_existing_tokens(): void
    {
        $this->signInManager(['user:update']);

        $target = User::factory()->create();
        $token = $target->createToken('existing-device');

        $this->patchJson("/api/v1/users/{$target->id}", [
            'name' => 'Updated Name',
        ])->assertOk()->assertJsonPath('data.name', 'Updated Name');

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'email' => $target->email,
        ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
    }

    public function test_permission_change_revokes_the_targets_tokens(): void
    {
        $manager = $this->signInManager(['user:update']);
        $managerToken = $manager->createToken('manager-device');

        $target = User::factory()->create(['can_manage_articles' => true]);
        $targetToken = $target->createToken('editor-device');

        $this->patchJson("/api/v1/users/{$target->id}", [
            'can_manage_articles' => false,
        ])->assertOk()->assertJsonPath('data.can_manage_articles', false);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $targetToken->accessToken->id,
        ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $managerToken->accessToken->id,
        ]);
    }

    public function test_put_requires_all_user_fields(): void
    {
        $this->signInManager(['user:replace']);
        $target = User::factory()->create();

        $this->putJson("/api/v1/users/{$target->id}", [
            'name' => 'Incomplete replacement',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'email',
            'password',
            'is_manager',
            'can_manage_articles',
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'name' => $target->name,
        ]);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $this->signInManager(['user:update']);

        $target = User::factory()->create();
        $existing = User::factory()->create();

        $this->patchJson("/api/v1/users/{$target->id}", [
            'email' => $existing->email,
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'email' => $target->email,
        ]);
    }

    public function test_manager_cannot_delete_their_own_account(): void
    {
        $manager = $this->signInManager(['user:delete']);

        $this->deleteJson("/api/v1/users/{$manager->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $manager->id]);
    }

    public function test_deleting_user_revokes_tokens_and_preserves_articles(): void
    {
        $this->signInManager(['user:delete']);

        $target = User::factory()->create();
        $token = $target->createToken('target-device');

        $article = KnowledgeArticle::factory()
            ->for($target, 'author')
            ->create();

        $this->deleteJson("/api/v1/users/{$target->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'author_id' => null,
        ]);
    }

    public function test_manager_can_list_users_without_password_fields(): void
    {
        $this->signInManager(['user:read']);
        User::factory()->create();

        $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.password')
            ->assertJsonMissingPath('data.1.password');
    }

    public function test_manager_can_view_a_users_permissions(): void
    {
        $this->signInManager(['user:read']);

        $target = User::factory()->create([
            'is_manager' => false,
            'can_manage_articles' => true,
        ]);

        $this->getJson("/api/v1/users/{$target->id}")
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $target->id,
                    'name' => $target->name,
                    'email' => $target->email,
                    'is_manager' => false,
                    'can_manage_articles' => true,
                ],
            ]);
    }

    public function test_manager_can_replace_user_and_revoke_old_tokens(): void
    {
        $this->signInManager(['user:replace']);

        $target = User::factory()->create();
        $oldToken = $target->createToken('old-device');

        $this->putJson("/api/v1/users/{$target->id}", [
            'name' => 'Replacement User',
            'email' => $target->email,
            'password' => 'Replacement-password-123!',
            'is_manager' => false,
            'can_manage_articles' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Replacement User')
            ->assertJsonPath('data.can_manage_articles', true);

        $this->assertTrue(
            Hash::check('Replacement-password-123!', $target->fresh()->password)
        );

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $oldToken->accessToken->id,
        ]);
    }
}
