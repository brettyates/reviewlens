<?php

use App\Ai\CostCalculator;
use App\Ai\Data\TokenUsage;

it('matches a hand-calculated Opus 5.5 example with cache writes and reads', function () {
    // 1,000 in × $4 + 50,000 5m writes × $5 + 50,000 reads × $0.20 + 2,000 out × $20, per million:
    // 0.004 + 0.25 + 0.01 + 0.04 = $0.304
    $cost = (new CostCalculator)->cost([
        new TokenUsage('claude-opus-5-5', input: 1_000, output: 2_000, cacheWrite5m: 50_000, cacheRead: 50_000),
    ]);

    expect($cost->usd)->toBe(0.304)
        ->and($cost->rates)->toBe(['claude-opus-5-5' => [
            'input' => 4.0, 'cache_write_5m' => 5.0, 'cache_write_1h' => 8.0, 'cache_read' => 0.2, 'output' => 20.0,
        ]]);
});

it('prices 1-hour cache writes at their own rate', function () {
    // 10,000 1h writes × $8 + 100 out × $20 = 0.08 + 0.002
    $cost = (new CostCalculator)->cost([
        new TokenUsage('claude-opus-5-5', input: 0, output: 100, cacheWrite1h: 10_000),
    ]);

    expect($cost->usd)->toBe(0.082);
});

it('bills Haiku 5.5 at the long-context tier only above 100K prompt tokens', function () {
    $calculator = new CostCalculator;

    // Exactly 100,000 prompt tokens: base tier. 90,000 × 0.10 + 10,000 reads × 0.01 + 1,000 out × 0.50
    $base = $calculator->cost([new TokenUsage('claude-haiku-5-5', input: 90_000, output: 1_000, cacheRead: 10_000)]);
    expect($base->usd)->toBe(round((90_000 * 0.10 + 10_000 * 0.01 + 1_000 * 0.50) / 1e6, 6))
        ->and($base->rates['claude-haiku-5-5']['input'])->toBe(0.10);

    // 100,001 prompt tokens (input + reads + writes): the whole request at the long tier.
    $long = $calculator->cost([new TokenUsage('claude-haiku-5-5', input: 90_000, output: 1_000, cacheWrite5m: 1, cacheRead: 10_000)]);
    expect($long->usd)->toBe(round((90_000 * 0.50 + 1 * 0.625 + 10_000 * 0.05 + 1_000 * 2.50) / 1e6, 6))
        ->and($long->rates['claude-haiku-5-5']['input'])->toBe(0.50);
});

it('sums each model’s pass when a fallback served the reply', function () {
    $cost = (new CostCalculator)->cost([
        new TokenUsage('claude-opus-5-5', input: 1_000, output: 100),
        new TokenUsage('claude-opus-5', input: 1_000, output: 500),
    ]);

    // (1,000 × 4 + 100 × 20) + (1,000 × 5 + 500 × 25) = 6,000 + 17,500 per million
    expect($cost->usd)->toBe(0.0235)
        ->and(array_keys($cost->rates))->toBe(['claude-opus-5-5', 'claude-opus-5']);
});

it('returns null for a model with no configured rate', function () {
    expect((new CostCalculator)->cost([new TokenUsage('claude-unknown-1', input: 10, output: 10)]))->toBeNull();
});
