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
}
