<?php

namespace Tests\Feature;

use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeArticleTest extends TestCase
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

    public function test_article_is_a_draft_by_default(): void
    {
        $article = KnowledgeArticle::create([
            'title' => 'How to pay monthly installments',
            'body' => 'Contact your branch for payment instructions.',
            'category' => 'payments',
        ]);

        $article->refresh();

        $this->assertFalse($article->is_published);
        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'is_published' => false,
        ]);
    }

    public function test_article_belongs_to_its_author(): void
    {
        $author = User::factory()->create();

        $article = KnowledgeArticle::factory()
            ->for($author, 'author')
            ->create();

        $this->assertTrue($article->author->is($author));
    }

    public function test_deleting_author_preserves_article(): void
    {
        $author = User::factory()->create();

        $article = KnowledgeArticle::factory()
            ->for($author, 'author')
            ->create();

        $author->delete();

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'author_id' => null,
        ]);

        $this->assertNull($article->fresh()->author);
    }

    public function test_guest_can_list_only_published_articles(): void
    {
        $published = KnowledgeArticle::factory()->published()->create();
        KnowledgeArticle::factory()->create();

        $this->getJson('/api/v1/knowledge-articles')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.0.title', $published->title)
            ->assertJsonPath('data.0.body', $published->body)
            ->assertJsonPath('data.0.category', $published->category)
            ->assertJsonMissingPath('data.0.author_id');
    }

    public function test_category_filter_returns_only_published_articles_in_that_category(): void
    {
        $payment = KnowledgeArticle::factory()->published()->create([
            'category' => 'payments',
        ]);

        KnowledgeArticle::factory()->create(['category' => 'payments']);
        KnowledgeArticle::factory()->published()->create(['category' => 'claims']);

        $this->getJson('/api/v1/knowledge-articles?category=payments')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $payment->id);
    }

    public function test_category_filter_rejects_an_array(): void
    {
        $this->getJson('/api/v1/knowledge-articles?category[]=payments')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);
    }

    public function test_title_sort_works_with_the_category_filter(): void
    {
        $laterTitle = KnowledgeArticle::factory()->published()->create([
            'category' => 'payments',
            'title' => 'Monthly payments',
        ]);

        $firstTitle = KnowledgeArticle::factory()->published()->create([
            'category' => 'payments',
            'title' => 'Advance payments',
        ]);

        KnowledgeArticle::factory()->published()->create([
            'category' => 'claims',
            'title' => 'A claim guide',
        ]);

        $url = '/api/v1/knowledge-articles?category=payments';

        $this->getJson($url.'&sort=title')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $firstTitle->id)
            ->assertJsonPath('data.1.id', $laterTitle->id);
    }

    public function test_unsupported_sort_returns_a_validation_error(): void
    {
        $this->getJson('/api/v1/knowledge-articles?sort=password')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort']);
    }

    public function test_guest_can_read_a_published_article(): void
    {
        $article = KnowledgeArticle::factory()->published()->create();

        $this->getJson("/api/v1/knowledge-articles/{$article->id}")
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

    public function test_guest_cannot_read_a_draft_by_its_id(): void
    {
        $draft = KnowledgeArticle::factory()->create();

        $this->getJson("/api/v1/knowledge-articles/{$draft->id}")
            ->assertNotFound();
    }

    public function test_missing_article_returns_not_found(): void
    {
        $this->getJson('/api/v1/knowledge-articles/999')
            ->assertNotFound();
    }

    public function test_guest_can_include_the_article_authors_public_fields(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()
            ->for($author, 'author')
            ->published()
            ->create();

        $this->getJson("/api/v1/knowledge-articles/{$article->id}?include=author")
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $article->id,
                    'title' => $article->title,
                    'body' => $article->body,
                    'category' => $article->category,
                    'author' => [
                        'id' => $author->id,
                        'name' => $author->name,
                    ],
                ],
            ]);
    }

    public function test_including_a_missing_author_returns_null(): void
    {
        $article = KnowledgeArticle::factory()->published()->create([
            'author_id' => null,
        ]);

        $this->getJson("/api/v1/knowledge-articles/{$article->id}?include=author")
            ->assertOk()
            ->assertJsonStructure(['data' => ['author']])
            ->assertJsonPath('data.author', null);
    }

    public function test_unsupported_article_include_returns_a_validation_error(): void
    {
        $article = KnowledgeArticle::factory()->published()->create();

        $this->getJson("/api/v1/knowledge-articles/{$article->id}?include=tokens")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['include']);
    }

    public function test_writer_can_create_a_draft_under_their_own_account(): void
    {
        $writer = User::factory()->create();
        $token = $writer->createToken('editor', ['articles:write']);
        $fields = [
            'title' => 'How do I update my address?',
            'body' => 'Contact your branch to update your member record.',
            'category' => 'membership',
        ];

        $response = $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/knowledge-articles', $fields);

        $response->assertCreated()->assertJsonPath('data.is_published', false);

        $this->assertDatabaseHas('knowledge_articles', [
            ...$fields,
            'id' => $response->json('data.id'),
            'author_id' => $writer->id,
            'is_published' => false,
        ]);
    }

    public function test_guest_cannot_create_an_article(): void
    {
        $this->postJson('/api/v1/knowledge-articles', [])
            ->assertUnauthorized();

        $this->assertDatabaseCount('knowledge_articles', 0);
    }

    public function test_profile_read_token_cannot_create_an_article(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('profile', ['profile:read']);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/knowledge-articles', [])
            ->assertForbidden();

        $this->assertDatabaseCount('knowledge_articles', 0);
    }

    public function test_writer_cannot_skip_required_fields_or_assign_author_and_publication(): void
    {
        $writer = User::factory()->create();
        $token = $writer->createToken('editor', ['articles:write']);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/knowledge-articles', [
                'author_id' => User::factory()->create()->id,
                'is_published' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'title', 'body', 'category', 'author_id', 'is_published',
            ]);

        $this->assertDatabaseCount('knowledge_articles', 0);
    }

    public function test_author_can_change_only_the_title(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();
        $token = $author->createToken('editor', ['articles:write']);

        $this->withToken($token->plainTextToken)
            ->patchJson("/api/v1/knowledge-articles/{$article->id}", [
                'title' => 'Updated payment guide',
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated payment guide');

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'title' => 'Updated payment guide',
            'body' => $article->body,
            'category' => $article->category,
            'author_id' => $author->id,
            'is_published' => false,
        ]);
    }

    public function test_writer_cannot_edit_another_authors_article(): void
    {
        $article = KnowledgeArticle::factory()->create();
        $otherWriter = User::factory()->create();
        $token = $otherWriter->createToken('editor', ['articles:write']);

        $this->withToken($token->plainTextToken)
            ->patchJson("/api/v1/knowledge-articles/{$article->id}", [
                'title' => 'Unauthorized edit',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'title' => $article->title,
        ]);
    }

    public function test_author_with_read_only_token_cannot_edit(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();
        $token = $author->createToken('profile', ['profile:read']);

        $this->withToken($token->plainTextToken)
            ->patchJson("/api/v1/knowledge-articles/{$article->id}", [
                'title' => 'Blocked edit',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'title' => $article->title,
        ]);
    }

    public function test_author_can_replace_all_editable_article_fields(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->published()->create();
        $token = $author->createToken('editor', ['articles:write']);

        $replacement = [
            'title' => 'Updated claims guide',
            'body' => 'Bring your claim documents to your branch.',
            'category' => 'claims',
        ];

        $this->withToken($token->plainTextToken)
            ->putJson("/api/v1/knowledge-articles/{$article->id}", $replacement)
            ->assertOk();

        $this->assertDatabaseHas('knowledge_articles', [
            ...$replacement,
            'id' => $article->id,
            'author_id' => $author->id,
            'is_published' => true,
        ]);
    }

    public function test_incomplete_replacement_is_rejected_without_changing_the_article(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();
        $token = $author->createToken('editor', ['articles:write']);

        $this->withToken($token->plainTextToken)
            ->putJson("/api/v1/knowledge-articles/{$article->id}", [
                'title' => 'Incomplete replacement',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body', 'category']);

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'title' => $article->title,
            'body' => $article->body,
            'category' => $article->category,
        ]);
    }

    public function test_author_can_delete_the_selected_article(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();
        $otherArticle = KnowledgeArticle::factory()->for($author, 'author')->create();
        $token = $author->createToken('editor', ['articles:write']);

        $this->withToken($token->plainTextToken)
            ->deleteJson("/api/v1/knowledge-articles/{$article->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('knowledge_articles', ['id' => $article->id]);
        $this->assertDatabaseHas('knowledge_articles', ['id' => $otherArticle->id]);
    }

    public function test_writer_cannot_delete_another_authors_article(): void
    {
        $article = KnowledgeArticle::factory()->create();
        $otherWriter = User::factory()->create();
        $token = $otherWriter->createToken('editor', ['articles:write']);

        $this->withToken($token->plainTextToken)
            ->deleteJson("/api/v1/knowledge-articles/{$article->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('knowledge_articles', ['id' => $article->id]);
    }

    public function test_author_with_read_only_token_cannot_delete(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();
        $token = $author->createToken('profile', ['profile:read']);

        $this->withToken($token->plainTextToken)
            ->deleteJson("/api/v1/knowledge-articles/{$article->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('knowledge_articles', ['id' => $article->id]);
    }

    public function test_author_with_publish_permission_can_publish_a_draft(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();
        $token = $author->createToken('publisher', ['articles:publish']);

        $this->withToken($token->plainTextToken)
            ->patchJson("/api/v1/knowledge-articles/{$article->id}/publication", [
                'is_published' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_published', true);

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'is_published' => true,
        ]);
    }

    public function test_author_with_publish_permission_can_unpublish_an_article(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->published()->create();
        $token = $author->createToken('publisher', ['articles:publish']);

        $this->withToken($token->plainTextToken)
            ->patchJson("/api/v1/knowledge-articles/{$article->id}/publication", [
                'is_published' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_published', false);

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'is_published' => false,
        ]);
    }

    public function test_publish_permission_does_not_allow_publishing_another_authors_article(): void
    {
        $article = KnowledgeArticle::factory()->create();
        $otherWriter = User::factory()->create();
        $token = $otherWriter->createToken('publisher', ['articles:publish']);

        $this->withToken($token->plainTextToken)
            ->patchJson("/api/v1/knowledge-articles/{$article->id}/publication", [
                'is_published' => true,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'is_published' => false,
        ]);
    }

    public function test_write_permission_alone_cannot_publish_an_article(): void
    {
        $author = User::factory()->create();
        $article = KnowledgeArticle::factory()->for($author, 'author')->create();
        $token = $author->createToken('editor', ['articles:write']);

        $this->withToken($token->plainTextToken)
            ->patchJson("/api/v1/knowledge-articles/{$article->id}/publication", [
                'is_published' => true,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('knowledge_articles', [
            'id' => $article->id,
            'is_published' => false,
        ]);
    }
}
