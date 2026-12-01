<?php

namespace App\Ai;

use App\Ai\Contracts\AiClient;
use App\Ai\Data\AiRequest;
use App\Ai\Data\ReviewsBlock;
use App\Ai\Exceptions\AiCallFailed;
use App\Chat\Data\AnalystVerdict;
use App\Enums\AiPurpose;
use App\Enums\DeclineCategory;
use App\Models\Subject;

/**
 * The answer call (the primary guard): the analyst prompt, the cached reviews block, prior
 * turns and the question, answered as structured JSON.
 */
class ReviewAnalyst
{
    public const PROMPT_FILE = 'analyst.md';

    public function __construct(private readonly AiClient $ai) {}

    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $history
     */
    public function answer(
        Subject $subject,
        ReviewsBlock $block,
        array $history,
        string $question,
        AiPurpose $purpose = AiPurpose::Answer,
        ?int $conversationId = null,
        ?int $messageId = null,
    ): AnalystVerdict {
        $request = $this->request($subject, $block, $history, $question, $purpose, $conversationId, $messageId);

        try {
            $result = $this->ai->send($request);
        } catch (AiCallFailed $e) {
            return AnalystVerdict::failed($e->getMessage(), $e->aiCallId);
        }

        if ($result->refused()) {
            $category = $result->stopDetails['category'] ?? null;

            return new AnalystVerdict(AnalystVerdict::REFUSED, aiCallId: $result->aiCallId, refusalCategory: is_string($category) ? $category : null);
        }

        return self::verdict($result->data, $result->aiCallId);
    }

    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $history
     */
    public function request(
        Subject $subject,
        ReviewsBlock $block,
        array $history,
        string $question,
        AiPurpose $purpose = AiPurpose::Answer,
        ?int $conversationId = null,
        ?int $messageId = null,
    ): AiRequest {
        [$system, $version] = Prompt::render(self::PROMPT_FILE, $subject);

        return new AiRequest(
            purpose: $purpose,
            model: (string) config('ai.models.answer'),
            promptVersion: $version,
            systemPrompt: $system,
            messages: [...$history, ['role' => 'user', 'content' => $question]],
            maxTokens: (int) config('ai.answer.max_tokens'),
            effort: (string) config('ai.answer.effort'),
            reviews: $block,
            cacheReviews: true,
            jsonSchema: self::schema(),
            subjectId: $subject->id,
            ingestionId: $block->ingestionId,
            conversationId: $conversationId,
            messageId: $messageId,
        );
    }

    /**
     * Checks the reply against the schema in PHP; anything malformed is a failure.
     *
     * @param  array<string, mixed>|null  $data
     */
    public static function verdict(?array $data, ?int $aiCallId = null): AnalystVerdict
    {
        $inScope = $data['in_scope'] ?? null;
        $answer = $data['answer_markdown'] ?? null;
        $ids = $data['cited_review_ids'] ?? null;
        $rawCategory = $data['decline_category'] ?? null;

        if (! is_bool($inScope) || ! is_string($answer) || ! is_array($ids)) {
            return AnalystVerdict::failed('The answer did not match the schema.', $aiCallId);
        }

        $category = is_string($rawCategory) ? DeclineCategory::tryFrom($rawCategory) : null;

        if ($rawCategory !== null && $category === null) {
            return AnalystVerdict::failed('The answer had an unknown decline category.', $aiCallId);
        }

        return new AnalystVerdict(
            status: AnalystVerdict::OK,
            inScope: $inScope,
            category: $category,
            answer: trim($answer),
            citedReviewIds: array_values(array_filter($ids, 'is_int')),
            aiCallId: $aiCallId,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['in_scope', 'decline_category', 'answer_markdown', 'cited_review_ids'],
            'properties' => [
                'in_scope' => ['type' => 'boolean'],
                'decline_category' => [
                    'anyOf' => [
                        ['type' => 'string', 'enum' => DeclineCategory::values()],
                        ['type' => 'null'],
                    ],
                ],
                'answer_markdown' => ['type' => 'string'],
                'cited_review_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
            ],
        ];
    }
}
