<?php

namespace App\Reviews\Data;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The one review shape everything after the provider boundary works from.
 *
 * Reviewer names are never part of it: nothing downstream needs them, so they're never
 * stored. Ratings are always 1–5. A provider on another scale maps to 1–5 and keeps
 * `original_rating` and `original_scale` in metadata.
 */
final readonly class NormalizedReview
{
    public CarbonImmutable $publishedAt;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $provider,
        public string $externalId,
        public int $rating,
        public ?string $title,
        public string $body,
        CarbonImmutable $publishedAt,
        public ?string $language = null,
        public array $metadata = [],
    ) {
        if ($provider === '') {
            throw new InvalidArgumentException('A review needs a provider.');
        }

        if ($externalId === '') {
            throw new InvalidArgumentException('A review needs an external ID.');
        }

        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException("A review rating must be 1–5, got {$rating}.");
        }

        if (trim($body) === '') {
            throw new InvalidArgumentException('A review needs a body.');
        }

        $this->publishedAt = $publishedAt->utc();
    }
}
