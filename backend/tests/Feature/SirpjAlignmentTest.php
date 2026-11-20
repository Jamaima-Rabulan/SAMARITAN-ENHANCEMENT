<?php

namespace Tests\Feature;

use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Isolated SQLite fixtures; does not import or modify the supplied MySQL data. */
class SirpjAlignmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['jwt.secret' => str_repeat('s', 64), 'cache.default' => 'array']);
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('code');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->integer('role_id');
            $t->integer('branch_id')->nullable();
            $t->string('email')->unique();
            $t->string('password_hash');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('full_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('avatar_path')->nullable();
            $t->unsignedInteger('auth_version')->default(1);
            $t->timestamps();
        });
        (require database_path('migrations/2026_10_13_130242_create_personal_access_tokens_table.php'))->up();
        Schema::create('ai_knowledge_articles', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('category');
            $t->text('body');
            $t->boolean('is_public');
            $t->integer('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            foreach (['user_id', 'user_email', 'user_role', 'action', 'table_name', 'record_id', 'old_values', 'new_values', 'ip_address', 'user_agent'] as $column) {
                $t->text($column)->nullable();
            }
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('two_factor_secrets', function (Blueprint $t) {
            $t->integer('user_id')->primary();
            $t->timestamp('confirmed_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->id();
            $t->string('token_hash')->unique();
            $t->integer('user_id');
            $t->timestamp('expires_at');
            $t->string('ip_address')->nullable();
            $t->text('user_agent')->nullable();
            $t->timestamp('last_active_at')->nullable();
        });
        DB::table('roles')->insert([['id' => 1, 'code' => 'admin'], ['id' => 5, 'code' => 'customer']]);
    }

    private function actor(int $role = 1): User
    {
        $u = User::factory()->create(['role_id' => $role]);
        if ($role !== 5) {
            DB::table('two_factor_secrets')->insert(['user_id' => $u->id, 'confirmed_at' => now()]);
        }

return $u;
    }

    private function token(User $user): array
    {
        return ['Authorization' => 'Bearer '.auth('api')->login($user)];
    }

    private function payload(array $attributes = []): array
    {
        return ['data' => ['attributes' => $attributes + ['title' => 'Test', 'category' => 'faq', 'body' => 'Content', 'is_public' => true]]];
    }

    public function test_anonymous_requests_use_standard_errors(): void
    {
        $this->getJson('/api/v1/knowledge')->assertStatus(401)->assertJsonPath('errors.0.status', 401);
    }

    public function test_customer_cannot_manage_articles(): void
    {
        $this->getJson('/api/v1/knowledge', $this->token($this->actor(5)))->assertForbidden();
    }

    public function test_crud_and_put_patch_are_distinct(): void
    {
        $headers = $this->token($actor = $this->actor());
        $created = $this->postJson('/api/v1/knowledge', $this->payload(), $headers)->assertCreated();
        $id = $created->json('data.id');
        $this->patchJson("/api/v1/knowledge/$id", ['data' => ['attributes' => ['title' => 'Changed']]], $headers)->assertOk()->assertJsonPath('data.attributes.body', 'Content');
        $this->putJson("/api/v1/knowledge/$id", ['data' => ['attributes' => ['title' => 'Incomplete']]], $headers)->assertUnprocessable();
        $this->putJson("/api/v1/knowledge/$id", $this->payload(['title' => 'Replaced']), $headers)->assertOk();
        $this->deleteJson("/api/v1/knowledge/$id", [], $headers)->assertOk();
        $this->getJson("/api/v1/knowledge/$id", $headers)->assertNotFound();
    }

    public function test_nested_lookup_does_not_escape_parent(): void
    {
        $actor = $this->actor();
        $other = $this->actor();
        $article = KnowledgeArticle::factory()->create(['updated_by' => $other->id]);
        $this->getJson("/api/v1/users/{$actor->id}/knowledge/{$article->id}", $this->token($actor))->assertNotFound();
    }

    public function test_sort_filter_and_optional_relationships(): void
    {
        $actor = $this->actor();
        $headers = $this->token($actor);
        KnowledgeArticle::factory()->create(['title' => 'Alpha', 'updated_by' => $actor->id]);
        KnowledgeArticle::factory()->create(['title' => 'Zulu', 'updated_by' => $actor->id]);
        $this->getJson('/api/v1/knowledge?sort=-title', $headers)->assertOk()->assertJsonPath('data.0.attributes.title', 'Zulu')->assertJsonMissingPath('data.0.attributes.body')->assertJsonMissingPath('data.0.includes');
        $this->getJson('/api/v1/knowledge?filter[q]=Alpha&include=author', $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.includes.id', $actor->id);
    }

    public function test_unvalidated_owner_attribute_is_rejected(): void
    {
        $this->postJson('/api/v1/knowledge', $this->payload(['updated_by' => 999]), $this->token($this->actor()))->assertUnprocessable();
    }

    public function test_missing_token_abilities_fail_closed(): void
    {
        $actor = $this->actor();
        $token = auth('api')->claims(['abilities' => []])->login($actor);
        $this->getJson('/api/v1/knowledge', ['Authorization' => 'Bearer '.$token])->assertForbidden();
    }

    public function test_disabled_accounts_are_denied(): void
    {
        $actor = $this->actor();
        $headers = $this->token($actor);
        $actor->update(['is_active' => false]);
        $this->getJson('/api/v1/knowledge', $headers)->assertForbidden();
    }

    public function test_status_contract(): void
    {
        $this->getJson('/api/status')->assertOk()->assertExactJson(['data' => null, 'message' => 'API is working', 'status' => 200]);
    }
}
