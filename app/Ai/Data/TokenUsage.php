<?php

namespace App\Ai\Data;

/**
 * Token counts for one sampling pass by one model.
 */
final readonly class TokenUsage
{
    public function __construct(
        public string $model,
        public int $input,
        public int $output,
        public int $cacheWrite5m = 0,
        public int $cacheWrite1h = 0,
        public int $cacheRead = 0,
    ) {}

    public function cacheWrite(): int
    {
        return $this->cacheWrite5m + $this->cacheWrite1h;
    }

    /**
     * The prompt size a tiered rate is picked by.
     */
    public function promptTokens(): int
    {
        return $this->input + $this->cacheRead + $this->cacheWrite();
    }
}
