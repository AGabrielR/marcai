<?php

namespace Database\Factories;

use App\Enums\ReviewAuthor;
use App\Models\Review;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    protected $model = Review::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'appointment_id' => null,
            'author' => ReviewAuthor::Cliente,
            'author_name' => fake()->name(),
            'score' => fake()->numberBetween(0, 10),
            'ease_score' => fake()->numberBetween(0, 10),
            'system_score' => fake()->numberBetween(0, 10),
            'features_score' => fake()->numberBetween(0, 10),
            'comment' => null,
        ];
    }

    public function score(int $score): static
    {
        return $this->state(fn (array $attributes) => ['score' => $score]);
    }

    public function fromTenant(): static
    {
        return $this->state(fn (array $attributes) => ['author' => ReviewAuthor::Tenant]);
    }
}
