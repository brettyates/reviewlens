<?php

namespace App\Chat\Data;

use App\Enums\DeclineCategory;

/**
 * The Haiku scope check's verdict: in_scope, out_of_scope or unsure, or refused/failed when
 * the call didn't give one.
 */
final readonly class ScopeVerdict
{
    public const IN_SCOPE = 'in_scope';

    public const OUT_OF_SCOPE = 'out_of_scope';

    public const UNSURE = 'unsure';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    public function __construct(
        public string $verdict,
        public ?DeclineCategory $category = null,
        public string $reason = '',
        public ?int $aiCallId = null,
        public ?string $error = null,
    ) {}

    public static function failed(string $error, ?int $aiCallId = null): self
    {
        return new self(self::FAILED, aiCallId: $aiCallId, error: $error);
    }

    public function errored(): bool
    {
        return $this->verdict === self::FAILED || $this->verdict === self::REFUSED;
    }

    /**
     * @return array<string, mixed>
     */
    public function toGuard(): array
    {
        return [
            'verdict' => $this->verdict,
            'category' => $this->category?->value,
            'reason' => $this->reason,
            'error' => $this->error,
            'ai_call_id' => $this->aiCallId,
        ];
    }
}
