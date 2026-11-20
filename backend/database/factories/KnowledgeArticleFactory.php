<?php

namespace Database\Factories;

use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class KnowledgeArticleFactory extends Factory
{
    protected $model = KnowledgeArticle::class;

    public function definition(): array
    {
        return ['title' => fake()->sentence(), 'category' => 'faq', 'body' => fake()->paragraph(), 'is_public' => true, 'updated_by' => User::factory()];
    }
}
