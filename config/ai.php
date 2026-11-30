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

    'models' => [
        'answer' => 'claude-opus-5-5',
        'scope_check' => 'claude-haiku-5-5',
        'themes' => 'claude-opus-5-5',
    ],

    'themes' => [
        'effort' => 'medium',
        'max_tokens' => 16000,
    ],

    // Models that opt into server-side fallbacks (beta server-side-fallback-2026-07-01).
    'fallbacks' => [
        'claude-opus-5-5' => 'default',
    ],

    'rates_checked_on' => '2026-11-30',

    'rates_source' => 'https://platform.claude.com/docs/en/about-claude/pricing',

    /*
    | USD per million tokens. A `long_context` tier bills the whole request at its rates when
    | the prompt (input + cache read + cache write) exceeds `above_prompt_tokens`.
    */
    'rates' => [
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
