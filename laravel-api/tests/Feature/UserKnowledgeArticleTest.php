<?php

namespace Tests\Feature;

use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UserKnowledgeArticleTest extends TestCase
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

    public function test_list_contains_only_the_selected_authors_published_articles(): void
    {
        $author = User::factory()->create();

        $published = KnowledgeArticle::factory()
            ->for($author, 'author')
            ->published()
            ->create();

        KnowledgeArticle::factory()->for($author, 'author')->create();
        KnowledgeArticle::factory()->published()->create();

        $this->getJson("/api/v1/users/{$author->id}/knowledge-articles")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id);
    }

    public function test_category_filter_and_title_sort_work_within_the_author(): void
    {
        $author = User::factory()->create();

        $first = KnowledgeArticle::factory()
            ->for($author, 'author')
            ->published()
            ->create([
                'title' => 'Advance payments',
                'category' => 'payments',
            ]);

        $second = KnowledgeArticle::factory()
            ->for($author, 'author')
            ->published()
            ->create([
                'title' => 'Monthly payments',
                'category' => 'payments',
            ]);

        KnowledgeArticle::factory()
            ->for($author, 'author')
            ->published()
            ->create(['category' => 'claims']);

        $url = "/api/v1/users/{$author->id}/knowledge-articles";

        $this->getJson($url.'?category=payments&sort=title')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id);
    }

    public function test_missing_author_returns_not_found(): void
    {
        $this->getJson('/api/v1/users/999/knowledge-articles')
            ->assertNotFound();
    }

    public function test_invalid_nested_filters_return_validation_errors(): void
    {
        $author = User::factory()->create();
        $url = "/api/v1/users/{$author->id}/knowledge-articles";

        $this->getJson($url.'?category[]=payments&sort=unsupported')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category', 'sort']);
    }

    public function test_published_article_can_be_read_under_its_author(): void
    {
        $author = User::factory()->create();

        $article = KnowledgeArticle::factory()
            ->for($author, 'author')
            ->published()
            ->create();

        $this->getJson("/api/v1/users/{$author->id}/knowledge-articles/{$article->id}")
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $article->id,
                    'title' => $article->title,
                    'body' => $article->body,
                    'category' => $article->category,
                ],
            ]);
    }

    public function test_article_cannot_be_read_under_another_author(): void
    {
        $otherAuthor = User::factory()->create();
        $article = KnowledgeArticle::factory()->published()->create();

        $this->getJson("/api/v1/users/{$otherAuthor->id}/knowledge-articles/{$article->id}")
            ->assertNotFound();
    }

    public function test_draft_cannot_be_read_under_its_author(): void
    {
        $author = User::factory()->create();

        $draft = KnowledgeArticle::factory()
            ->for($author, 'author')
            ->create();

        $this->getJson("/api/v1/users/{$author->id}/knowledge-articles/{$draft->id}")
            ->assertNotFound();
    }

    public function test_author_can_create_a_draft_under_their_own_url(): void
    {
        $author = User::factory()->create();
        Sanctum::actingAs($author, ['articles:write']);

        $response = $this->postJson(
            "/api/v1/users/{$author->id}/knowledge-articles",
            [
                'title' => 'Nested payment guide',
                'body' => 'Contact your branch for payment instructions.',
                'category' => 'payments',
            ],
        );

        $response->assertCreated()
            ->assertJsonPath('data.is_published', false);

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $response->json('data.id'),
            'author_id' => $author->id,
            'title' => 'Nested payment guide',
            'is_published' => false,
        ]);
    }

    public function test_writer_cannot_create_an_article_under_another_user(): void
    {
        $writer = User::factory()->create();
        $otherUser = User::factory()->create();
        Sanctum::actingAs($writer, ['articles:write']);

        $this->postJson(
            "/api/v1/users/{$otherUser->id}/knowledge-articles",
            [
                'title' => 'Unauthorized article',
                'body' => 'This must not be saved.',
                'category' => 'payments',
            ],
        )->assertForbidden();

        $this->assertDatabaseCount('knowledge_articles', 0);
    }

    #[TestWith(['PATCH'])]
    #[TestWith(['PUT'])]
    public function test_author_can_update_an_article_through_the_nested_url(
        string $method
    ): void {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();

        Sanctum::actingAs($author, ['articles:write']);

        $this->json(
            $method,
            "/api/v1/users/{$author->id}/knowledge-articles/{$article->id}",
            [
                'title' => 'Updated nested guide',
                'body' => 'Updated instructions.',
                'category' => 'membership',
            ],
        )->assertOk()->assertJsonPath('data.title', 'Updated nested guide');

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'author_id' => $author->id,
            'title' => 'Updated nested guide',
            'body' => 'Updated instructions.',
            'category' => 'membership',
        ]);
    }

    public function test_author_can_delete_an_article_through_the_nested_url(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();

        Sanctum::actingAs($author, ['articles:write']);

        $this->deleteJson(
            "/api/v1/users/{$author->id}/knowledge-articles/{$article->id}"
        )->assertNoContent();

        $this->assertDatabaseMissing('knowledge_articles', [
            'id' => $article->id,
        ]);
    }

    #[TestWith(['PATCH'])]
    #[TestWith(['PUT'])]
    #[TestWith(['DELETE'])]
    public function test_nested_mutations_reject_an_article_under_the_wrong_user(
        string $method
    ): void {
        $author = User::factory()->create();
        $wrongUser = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();

        Sanctum::actingAs($author, ['articles:write']);

        $this->json(
            $method,
            "/api/v1/users/{$wrongUser->id}/knowledge-articles/{$article->id}",
            [
                'title' => 'Blocked change',
                'body' => 'Blocked body.',
                'category' => 'claims',
            ],
        )->assertNotFound();

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'author_id' => $author->id,
            'title' => $article->title,
            'body' => $article->body,
            'category' => $article->category,
        ]);
    }
}
