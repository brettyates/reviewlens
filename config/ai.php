<?php

/*
| Claude models and per-token rates. Model IDs and rates live here only: cost is worked
| out from them at call time, and each ai_calls row stores the rates it used.
*/

return [

    'api_key' => env('ANTHROPIC_API_KEY'),

    // The SDK retries 408/409/429/5xx itself.
    'max_retries' => (int) env('ANTHROPIC_MAX_RETRIES', 2),

    'timeout' => (float) env('ANTHROPIC_TIMEOUT', 170),

    // Sonnet 5.5 for answers and themes (Brett, Phase 3); Haiku 5.5 for the scope check.
    'models' => [
        'answer' => 'claude-sonnet-5-5',
        'scope_check' => 'claude-haiku-5-5',
        'themes' => 'claude-sonnet-5-5',
    ],

    'themes' => [
        'effort' => 'medium',
        'max_tokens' => 16000,
    ],

    // The answer call. Thinking stays adaptive (Sonnet 5.5 rejects `disabled`); effort sets its depth.
    'answer' => [
        'effort' => 'medium',
        'max_tokens' => 8000,
        // Prior turns sent with each question (spec §5).
        'history_turns' => 20,
    ],

    'scope_check' => [
        'max_tokens' => 2048,
        'history_turns' => 4,
    ],

    'question_max_chars' => 500,

    /*
    | The reviews block budget: 75K estimated tokens at ~2.8 bytes per token (210,000 bytes),
    | newest reviews first, each review's title and body capped at review_max_chars.
    */
    'reviews_block_max_bytes' => 210_000,

    'review_max_chars' => 2_000,

    // Seconds the answer and scope calls may run in parallel child processes.
    'parallel_timeout' => 500,

    // Global AI spend per UTC day, from ai_calls.cost_usd. At or above it, new questions and
    // theme extractions are refused without calling the API.
    'daily_spend_cap_usd' => (float) env('AI_DAILY_SPEND_CAP_USD', 10),

    // Models that opt into server-side fallbacks (beta server-side-fallback-2026-07-01). On
    // Sonnet 5.5, "default" retries cyber and frontier_llm declines on Claude Sonnet 5.
    // Haiku 5.5 has no server-side fallback.
    'fallbacks' => [
        'claude-opus-5-5' => 'default',
        'claude-sonnet-5-5' => 'default',
    ],

    'rates_checked_on' => '2026-11-30',

    'rates_source' => 'https://platform.claude.com/docs/en/about-claude/pricing',

    /*
    | USD per million tokens. A `long_context` tier bills the whole request at its rates when
    | the prompt (input + cache read + cache write) exceeds `above_prompt_tokens`.
    */
    'rates' => [
        // No long-context tier: the whole 1M window is billed at these rates.
        'claude-sonnet-5-5' => [
            'input' => 2.00,
            'cache_write_5m' => 2.50,
            'cache_write_1h' => 4.00,
            'cache_read' => 0.10,
            'output' => 10.00,
        ],
        // A server-side fallback from Sonnet 5.5 may be served by this model.
        'claude-sonnet-5' => [
            'input' => 2.00,
            'cache_write_5m' => 2.50,
            'cache_write_1h' => 4.00,
            'cache_read' => 0.20,
            'output' => 10.00,
        ],
        // Answers and themes before Phase 3; kept so earlier rows and tests can be costed.
        'claude-opus-5-5' => [
            'input' => 4.00,
            'cache_write_5m' => 5.00,
            'cache_write_1h' => 8.00,
            'cache_read' => 0.20,
            'output' => 20.00,
        ],
        'claude-haiku-5-5' => [
            'input' => 0.10,
            'cache_write_5m' => 0.125,
            'cache_write_1h' => 0.20,
            'cache_read' => 0.01,
            'output' => 0.50,
            'long_context' => [
                'above_prompt_tokens' => 100_000,
                'input' => 0.50,
                'cache_write_5m' => 0.625,
                'cache_write_1h' => 1.00,
                'cache_read' => 0.05,
                'output' => 2.50,
            ],
        ],
        // A server-side fallback from Opus 5.5 may be served by this model.
        'claude-opus-5' => [
            'input' => 5.00,
            'cache_write_5m' => 6.25,
            'cache_write_1h' => 10.00,
            'cache_read' => 0.50,
            'output' => 25.00,
        ],
    ],

];
