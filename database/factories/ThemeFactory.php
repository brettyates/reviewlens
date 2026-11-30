<?php

namespace Database\Factories;

use App\Enums\ThemeKind;
use App\Models\Ingestion;
use App\Models\Subject;
use App\Models\Theme;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Theme>
 */
class ThemeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            // The subject's latest ingestion, or a new succeeded one.
            'ingestion_id' => fn (array $attributes) => Ingestion::query()->where('subject_id', $attributes['subject_id'])->latest('id')->value('id')
                ?? Ingestion::factory()->succeeded()->create(['subject_id' => $attributes['subject_id']])->id,
            'kind' => ThemeKind::Praise,
            'label' => fake()->words(3, true),
            'summary' => fake()->sentence(),
            'review_count' => 0,
            'review_ids' => [],
            'position' => 0,
        ];
    }
}
