<?php

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

// Unit tests get the container (config, Http fakes) but no database.
pest()->extend(TestCase::class)->in('Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** A current, real desktop Chrome user agent: passes the bot filter. */
const CHROME_UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36';

/**
 * A recorded App Store response from tests/Fixtures/app_store/.
 */
function appStoreFixture(string $name): string
{
    $contents = file_get_contents(__DIR__."/Fixtures/app_store/{$name}.json");

    if ($contents === false) {
        throw new RuntimeException("Missing fixture {$name}.");
    }

    return $contents;
}

/**
 * @return array<string, mixed>
 */
function appStoreFixtureJson(string $name): array
{
    return json_decode(appStoreFixture($name), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Apple serves both endpoints as text/javascript, with a JSON body.
 */
function appleResponse(string|array $body, int $status = 200): PromiseInterface
{
    return Http::response(
        is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body,
        $status,
        ['Content-Type' => 'text/javascript; charset=UTF-8'],
    );
}

function feedUrl(int $page, string $storefront = 'us', string $appId = '284882215'): string
{
    return "itunes.apple.com/{$storefront}/rss/customerreviews/page={$page}/id={$appId}/*";
}

/**
 * A recorded-shape Anthropic API response from tests/Fixtures/anthropic/, for the SDK's
 * PSR-18 transporter.
 */
function anthropicResponse(string $name, int $status = 200, string $requestId = 'req_01Fixture'): Response
{
    $body = file_get_contents(__DIR__."/Fixtures/anthropic/{$name}.json");

    if ($body === false) {
        throw new RuntimeException("Missing fixture {$name}.");
    }

    return new Response($status, ['Content-Type' => 'application/json', 'request-id' => $requestId], $body);
}

/**
 * A Messages API response whose text is the given structured output.
 */
function anthropicMessage(string $model, array $data, int $input = 0, int $cacheWrite = 0, int $cacheRead = 0, int $output = 0): Response
{
    return new Response(200, ['Content-Type' => 'application/json', 'request-id' => 'req_01Chat'], (string) json_encode([
        'id' => 'msg_01Chat',
        'type' => 'message',
        'role' => 'assistant',
        'model' => $model,
        'content' => [['type' => 'text', 'text' => json_encode($data)]],
        'stop_reason' => 'end_turn',
        'stop_sequence' => null,
        'stop_details' => null,
        'usage' => [
            'input_tokens' => $input,
            'cache_creation_input_tokens' => $cacheWrite,
            'cache_read_input_tokens' => $cacheRead,
            'cache_creation' => ['ephemeral_5m_input_tokens' => $cacheWrite, 'ephemeral_1h_input_tokens' => 0],
            'output_tokens' => $output,
            'service_tier' => 'standard',
        ],
    ]));
}

/**
 * The attributes of an ai_calls row, for seeding spend.
 *
 * @return array<string, mixed>
 */
function aiCallRow(string $cost = '0.100000', AiPurpose $purpose = AiPurpose::Answer, mixed $at = null, ?int $messageId = null): array
{
    return [
        'purpose' => $purpose,
        'model' => 'claude-sonnet-5-5',
        'prompt_version' => 'analyst.md@000000000000',
        'max_tokens' => 8000,
        'request_messages' => ['system' => [['type' => 'text', 'text' => 'SECRET-PROMPT-TEXT']]],
        'response_content' => ['text' => 'SECRET-RESPONSE-TEXT'],
        'cost_usd' => $cost,
        'latency_ms' => 10,
        'status' => AiCallStatus::Ok,
        'message_id' => $messageId,
        'created_at' => $at ?? now(),
    ];
}

/*
|--------------------------------------------------------------------------
| Browser helpers
|--------------------------------------------------------------------------
|
| Viewports used by every responsive browser test (spec §4a), and a check that
| the page never scrolls sideways.
|
*/

/** @var array<string, array{0: int, 1: int}> */
const VIEWPORTS = [
    'mobile' => [375, 812],
    'desktop' => [1280, 800],
];

function assertNoHorizontalOverflow(mixed $page): void
{
    $fits = $page->script('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth');

    expect($fits)->toBeTrue('The page scrolls horizontally.');
}
