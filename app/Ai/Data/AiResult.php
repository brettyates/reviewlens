<?php

namespace App\Ai\Data;

use App\Enums\AiCallStatus;

final readonly class AiResult
{
    /**
     * @param  array<string, mixed>|null  $data  the decoded structured output
     * @param  array<string, mixed>|null  $stopDetails
     */
    public function __construct(
        public AiCallStatus $status,
        public ?array $data,
        public string $text,
        public ?string $stopReason,
        public ?array $stopDetails,
        public string $modelUsed,
        public ?int $aiCallId = null,
    ) {}

    public function refused(): bool
    {
        return $this->status === AiCallStatus::Refused;
    }
}
