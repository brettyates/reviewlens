<?php

namespace Database\Factories;

use App\Models\Review;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'external_id' => (string) fake()->unique()->numberBetween(10_000_000_000, 99_999_999_999),
            'rating' => fake()->numberBetween(1, 5),
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'author_display' => 'Reviewer '.fake()->numberBetween(1, 500),
            'published_at' => fake()->dateTimeBetween('-30 days'),
            'language' => null,
            'metadata' => ['app_version' => '1.0', 'vote_sum' => 0, 'vote_count' => 0],
        ];
    }
}
