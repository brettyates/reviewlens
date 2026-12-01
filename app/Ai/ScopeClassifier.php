<?php

namespace App\Ai;

use App\Ai\Contracts\AiClient;
use App\Ai\Data\AiRequest;
use App\Ai\Exceptions\AiCallFailed;
use App\Chat\Data\ScopeVerdict;
use App\Enums\AiPurpose;
use App\Enums\DeclineCategory;
use App\Models\Subject;
use Illuminate\Support\Str;

/**
 * The second guard layer: a Haiku call that sees the subject, its theme labels, the last few
 * turns and the question, but never review text.
 */
class ScopeClassifier
{
    public const PROMPT_FILE = 'scope-check.md';

    public function __construct(private readonly AiClient $ai) {}

    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $history
     */
    public function check(
        Subject $subject,
        array $history,
        string $question,
        AiPurpose $purpose = AiPurpose::ScopeCheck,
        ?int $conversationId = null,
        ?int $messageId = null,
        ?int $ingestionId = null,
    ): ScopeVerdict {
        try {
            $result = $this->ai->send($this->request($subject, $history, $question, $purpose, $conversationId, $messageId, $ingestionId));
        } catch (AiCallFailed $e) {
            return ScopeVerdict::failed($e->getMessage(), $e->aiCallId);
        }

        if ($result->refused()) {
            return new ScopeVerdict(ScopeVerdict::REFUSED, aiCallId: $result->aiCallId, error: 'The scope check was refused.');
        }

        return self::verdict($result->data, $result->aiCallId);
    }

    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $history
     */
    public function request(
        Subject $subject,
        array $history,
        string $question,
        AiPurpose $purpose = AiPurpose::ScopeCheck,
        ?int $conversationId = null,
        ?int $messageId = null,
        ?int $ingestionId = null,
    ): AiRequest {
        [$template, $version] = Prompt::load(self::PROMPT_FILE);

        $themes = $subject->themes()->pluck('label')->all();
        $system = strtr($template, [
            ...Prompt::placeholders($subject),
            '{themes}' => $themes === [] ? '(none extracted yet)' : implode('; ', $themes),
        ]);

        $turns = (int) config('ai.scope_check.history_turns');
        $recent = $turns > 0 ? array_slice($history, -$turns) : [];
        $lines = ['<conversation>'];

        foreach ($recent as $turn) {
            // Assistant answers are trimmed: the checker needs the topic, not the details.
            $content = $turn['role'] === 'assistant' ? Str::limit($turn['content'], 400) : $turn['content'];
            $lines[] = "<{$turn['role']}>".e($content)."</{$turn['role']}>";
        }

        $lines[] = '</conversation>';
        $lines[] = '<question>'.e($question).'</question>';
        $lines[] = 'Classify the question.';

        return new AiRequest(
            purpose: $purpose,
            model: (string) config('ai.models.scope_check'),
            promptVersion: $version,
            systemPrompt: $system,
            messages: [['role' => 'user', 'content' => implode("\n", $lines)]],
            maxTokens: (int) config('ai.scope_check.max_tokens'),
            effort: 'low',
            jsonSchema: self::schema(),
            subjectId: $subject->id,
            ingestionId: $ingestionId,
            conversationId: $conversationId,
            messageId: $messageId,
        );
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function verdict(?array $data, ?int $aiCallId = null): ScopeVerdict
    {
        $verdict = $data['verdict'] ?? null;
        $rawCategory = $data['category'] ?? null;
        $reason = $data['reason'] ?? '';

        if (! in_array($verdict, [ScopeVerdict::IN_SCOPE, ScopeVerdict::OUT_OF_SCOPE, ScopeVerdict::UNSURE], true)) {
            return ScopeVerdict::failed('The scope check did not match the schema.', $aiCallId);
        }

        $category = is_string($rawCategory) ? DeclineCategory::tryFrom($rawCategory) : null;

        return new ScopeVerdict(
            verdict: $verdict,
            // An out-of-scope verdict without a usable category still declines, as off topic.
            category: $verdict === ScopeVerdict::OUT_OF_SCOPE ? ($category ?? DeclineCategory::OffTopic) : null,
            reason: is_string($reason) ? Str::limit($reason, 300) : '',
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
            'required' => ['verdict', 'category', 'reason'],
            'properties' => [
                'verdict' => ['type' => 'string', 'enum' => [ScopeVerdict::IN_SCOPE, ScopeVerdict::OUT_OF_SCOPE, ScopeVerdict::UNSURE]],
                'category' => [
                    'anyOf' => [
                        ['type' => 'string', 'enum' => DeclineCategory::values()],
                        ['type' => 'null'],
                    ],
                ],
                'reason' => ['type' => 'string'],
            ],
        ];
    }
}
