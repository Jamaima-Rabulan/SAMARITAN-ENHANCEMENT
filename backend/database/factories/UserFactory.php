<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        $first = fake()->firstName();
        $last = fake()->lastName();

        return ['role_id' => 5, 'email' => fake()->unique()->safeEmail(), 'password_hash' => Hash::make('Password123!'), 'first_name' => $first, 'last_name' => $last, 'full_name' => "$first $last", 'is_active' => true];
    }
}
