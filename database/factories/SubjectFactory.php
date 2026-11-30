<?php

namespace Database\Factories;

use App\Enums\SubjectKind;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => 'app_store',
            'external_id' => (string) fake()->unique()->numberBetween(100_000_000, 1_999_999_999),
            'locale' => 'us',
            'kind' => SubjectKind::App,
            'name' => fake()->words(2, true),
            'icon_url' => null,
            'average_rating' => fake()->randomFloat(2, 1, 5),
            'rating_count' => fake()->numberBetween(0, 100_000),
            'metadata' => ['developer' => 'Example Developer', 'genre' => 'Utilities', 'current_version' => '1.0'],
            'last_ingested_at' => null,
        ];
    }
}
