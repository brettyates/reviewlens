<?php

namespace App\Ai\Data;

use App\Enums\AiPurpose;

/**
 * Everything one Claude request needs. Review text only ever arrives through $reviews,
 * which the recorder places in its own system block and logs as a reference.
 */
final readonly class AiRequest
{
    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $messages
     * @param  array<string, mixed>|null  $jsonSchema  structured output schema; null for plain text
     */
    public function __construct(
        public AiPurpose $purpose,
        public string $model,
        public string $promptVersion,
        public string $systemPrompt,
        public array $messages,
        public int $maxTokens,
        public ?string $effort = null,
        public ?ReviewsBlock $reviews = null,
        public bool $cacheReviews = false,
        public ?array $jsonSchema = null,
        public ?int $subjectId = null,
        public ?int $ingestionId = null,
        public ?int $conversationId = null,
        public ?int $messageId = null,
    ) {}
}
