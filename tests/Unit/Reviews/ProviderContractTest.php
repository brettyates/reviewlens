<?php

use App\Reviews\Data\NormalizedReview;
use App\Reviews\ProviderRegistry;
use Illuminate\Support\Facades\Http;

/*
 * Every provider in config/reviews.php must have an entry here: a link it supports and its
 * recorded feed pages in tests/Fixtures/<key>/. Each page must normalize to reviews that
 * meet the NormalizedReview invariants.
 */
const PROVIDER_CONTRACT_CASES = [
    'app_store' => [
        'url' => 'https://apps.apple.com/us/app/facebook/id284882215',
        'pages' => ['feed-us-page-1', 'feed-us-page-10', 'feed-gb-page-1', 'feed-single-entry'],
        'empty' => 'feed-no-entries',
    ],
];

it('has contract fixtures for every registered provider', function () {
    expect(array_keys(app(ProviderRegistry::class)->all()))
        ->toEqualCanonicalizing(array_keys(PROVIDER_CONTRACT_CASES));
});

it('normalizes each provider fixture page to valid reviews', function (string $key) {
    $case = PROVIDER_CONTRACT_CASES[$key];
    $provider = app(ProviderRegistry::class)->get($key);
    $ref = $provider->parseUrl($case['url']);

    expect($provider->supports($case['url']))->toBeTrue()
        ->and($provider->maxPages())->toBeGreaterThan(0);

    $body = '';
    Http::fake(['*' => function () use (&$body) {
        return Http::response($body);
    }]);

    foreach ($case['pages'] as $fixture) {
        $body = file_get_contents(base_path("tests/Fixtures/{$key}/{$fixture}.json"));

        $page = $provider->fetchPage($ref, 1);
        expect($page->entries)->not->toBeEmpty("{$fixture} has no entries");

        foreach ($page->entries as $entry) {
            $review = $provider->normalizer()->normalize($entry, $ref);

            expect($review)->toBeInstanceOf(NormalizedReview::class)
                ->and($review->provider)->toBe($key)
                ->and($review->externalId)->not->toBe('')
                ->and($review->rating)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(5)
                ->and(trim($review->body))->not->toBe('')
                ->and($review->publishedAt->utcOffset())->toBe(0)
                ->and($review->metadata)->toBeArray();
        }
    }

    $body = file_get_contents(base_path("tests/Fixtures/{$key}/{$case['empty']}.json"));
    $empty = $provider->fetchPage($ref, 1);

    expect($empty->entries)->toBe([])
        ->and($empty->isLast)->toBeTrue();
})->with(array_keys(PROVIDER_CONTRACT_CASES));

it('rejects a rating outside 1–5 and a blank body in the DTO itself', function () {
    $make = fn (int $rating, string $body) => new NormalizedReview(
        provider: 'app_store',
        externalId: '1',
        rating: $rating,
        title: null,
        body: $body,
        authorDisplay: null,
        publishedAt: now()->toImmutable(),
    );

    expect(fn () => $make(0, 'Fine'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $make(6, 'Fine'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $make(3, ' '))->toThrow(InvalidArgumentException::class)
        ->and($make(5, 'Fine')->rating)->toBe(5);
});
