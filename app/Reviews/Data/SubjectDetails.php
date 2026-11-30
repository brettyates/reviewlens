<?php

namespace App\Reviews\Data;

use App\Enums\SubjectKind;

final readonly class SubjectDetails
{
    /**
     * @param  array<string, mixed>  $metadata  For apps: developer, genre, current_version.
     */
    public function __construct(
        public SubjectKind $kind,
        public string $name,
        public ?string $iconUrl,
        public ?float $averageRating,
        public ?int $ratingCount,
        public array $metadata = [],
    ) {}
}
