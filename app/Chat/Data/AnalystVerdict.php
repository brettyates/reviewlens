<?php

namespace App\Chat\Data;

use App\Enums\DeclineCategory;

/**
 * The answer model's reply, already checked against its schema. Crosses a process boundary
 * (Concurrency), so it holds only scalars and enums.
 */
final readonly class AnalystVerdict
{
    public const OK = 'ok';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    /**
     * @param  list<int>  $citedReviewIds
     */
    public function __construct(
        public string $status,
        public bool $inScope = false,
        public ?DeclineCategory $category = null,
        public string $answer = '',
        public array $citedReviewIds = [],
        public ?int $aiCallId = null,
        public ?string $error = null,
        public ?string $refusalCategory = null,
    ) {}

    public static function failed(string $error, ?int $aiCallId = null): self
    {
        return new self(self::FAILED, aiCallId: $aiCallId, error: $error);
    }

    /**
     * @return array<string, mixed>
     */
    public function toGuard(): array
    {
        return [
            'status' => $this->status,
            'in_scope' => $this->status === self::OK ? $this->inScope : null,
            'category' => $this->category?->value,
            'refusal_category' => $this->refusalCategory,
            'error' => $this->error,
            'ai_call_id' => $this->aiCallId,
        ];
    }
}
