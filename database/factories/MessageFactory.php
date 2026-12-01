<?php

namespace Database\Factories;

use App\Enums\MessageOutcome;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'role' => MessageRole::User,
            'status' => MessageStatus::Done,
            'content' => fake()->sentence().'?',
            'cited_review_ids' => [],
        ];
    }

    public function assistant(): static
    {
        return $this->state(['role' => MessageRole::Assistant, 'outcome' => MessageOutcome::Answered, 'content' => fake()->paragraph()]);
    }

    public function pending(): static
    {
        return $this->state(['role' => MessageRole::Assistant, 'status' => MessageStatus::Pending, 'content' => '', 'outcome' => null]);
    }
}
