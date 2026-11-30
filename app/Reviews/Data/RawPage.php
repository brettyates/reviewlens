<?php

namespace App\Reviews\Data;

/**
 * One page of a provider's raw review entries, before normalization.
 */
final readonly class RawPage
{
    /**
     * @param  list<array<string, mixed>>  $entries
     */
    public function __construct(
        public array $entries,
        public bool $isLast,
    ) {}

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }
}
