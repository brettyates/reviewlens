<?php

namespace Database\Factories;

use App\Enums\IngestionStatus;
use App\Models\Ingestion;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ingestion>
 */
class IngestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'status' => IngestionStatus::Queued,
        ];
    }

    public function running(): static
    {
        return $this->state(fn () => ['status' => IngestionStatus::Running, 'started_at' => now()]);
    }

    public function succeeded(int $reviews = 100): static
    {
        return $this->state(fn () => [
            'status' => IngestionStatus::Succeeded,
            'pages_fetched' => (int) ceil($reviews / 50) + 1,
            'reviews_seen' => $reviews,
            'reviews_new' => $reviews,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ]);
    }

    public function failed(string $error = 'The App Store returned HTTP 500 for page 2 of the review feed. Try again later.'): static
    {
        return $this->state(fn () => [
            'status' => IngestionStatus::Failed,
            'pages_fetched' => 2,
            'reviews_seen' => 50,
            'reviews_new' => 50,
            'error' => $error,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ]);
    }
}
