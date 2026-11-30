<?php

namespace App\Ai;

use App\Ai\Data\Cost;
use App\Ai\Data\TokenUsage;

/**
 * Works out a call's cost from the per-model rates in config/ai.php.
 */
class CostCalculator
{
    private const RATE_KEYS = ['input', 'cache_write_5m', 'cache_write_1h', 'cache_read', 'output'];

    /**
     * Null when any entry's model has no configured rate.
     *
     * @param  list<TokenUsage>  $usages  one per sampling pass (several when a fallback ran)
     */
    public function cost(array $usages): ?Cost
    {
        $total = 0.0;
        $used = [];

        foreach ($usages as $usage) {
            $rates = $this->ratesFor($usage);

            if ($rates === null) {
                return null;
            }

            $total += (
                $usage->input * $rates['input']
                + $usage->cacheWrite5m * $rates['cache_write_5m']
                + $usage->cacheWrite1h * $rates['cache_write_1h']
                + $usage->cacheRead * $rates['cache_read']
                + $usage->output * $rates['output']
            ) / 1_000_000;

            $used[$usage->model] = $rates;
        }

        return new Cost(round($total, 6), $used);
    }

    /**
     * @return array<string, float>|null
     */
    public function ratesFor(TokenUsage $usage): ?array
    {
        /** @var array<string, mixed>|null $config */
        $config = config("ai.rates.{$usage->model}");

        if (! is_array($config)) {
            return null;
        }

        $long = $config['long_context'] ?? null;

        if (is_array($long) && $usage->promptTokens() > (int) $long['above_prompt_tokens']) {
            $config = $long;
        }

        $rates = [];

        foreach (self::RATE_KEYS as $key) {
            $rates[$key] = (float) $config[$key];
        }

        return $rates;
    }
}
