<?php

namespace App\Summary;

use App\Enums\IngestionStatus;
use App\Enums\ThemesStatus;

/**
 * Whether a subject's data is ready for analysis: at least MIN_REVIEWS reviews and themes
 * done (extracted, or kept because nothing changed).
 */
final readonly class Readiness
{
    public const MIN_REVIEWS = 20;

    private function __construct(
        public bool $ready,
        public ?string $reason,
        public string $message,
    ) {}

    public static function evaluate(int $reviewCount, ?IngestionStatus $latestIngestion, ?ThemesStatus $themes): self
    {
        if ($latestIngestion?->isActive() ?? false) {
            return new self(false, 'ingestion_running', 'Reviews are still being ingested.');
        }

        if ($reviewCount < self::MIN_REVIEWS) {
            $count = $reviewCount === 1 ? '1 review' : "{$reviewCount} reviews";

            return new self(false, 'too_few_reviews', "Only {$count}: at least ".self::MIN_REVIEWS.' are needed for a reliable analysis.');
        }

        if ($themes === ThemesStatus::Failed) {
            return new self(false, 'themes_failed', 'Theme extraction failed. Refresh the reviews to try again.');
        }

        if ($themes === null || ! $themes->isDone()) {
            return new self(false, 'themes_pending', 'Themes are still being extracted.');
        }

        return new self(true, null, 'Ready for analysis');
    }

    /**
     * @return array{ready: bool, reason: string|null, message: string}
     */
    public function toArray(): array
    {
        return ['ready' => $this->ready, 'reason' => $this->reason, 'message' => $this->message];
    }
}
