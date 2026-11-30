<?php

namespace App\Ai\Data;

final readonly class Cost
{
    /**
     * @param  array<string, array<string, float>>  $rates  the rates used, keyed by model ID
     */
    public function __construct(
        public float $usd,
        public array $rates,
    ) {}
}
