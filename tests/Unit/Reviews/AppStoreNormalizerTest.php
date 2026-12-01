<?php

use App\Reviews\Data\NormalizedReview;
use App\Reviews\Data\SubjectRef;
use App\Reviews\Exceptions\UnnormalizableReview;
use App\Reviews\ProviderRegistry;
use App\Reviews\Providers\AppStore\AppStoreNormalizer;
use Illuminate\Support\Facades\Http;

function usRef(): SubjectRef
{
    return new SubjectRef('app_store', '284882215', 'us');
}

function firstUsEntry(): array
{
    return appStoreFixtureJson('feed-us-page-1')['feed']['entry'][0];
}

it('maps an Apple feed entry to a normalized review', function () {
    $review = (new AppStoreNormalizer)->normalize(firstUsEntry(), usRef());

    expect($review)->toBeInstanceOf(NormalizedReview::class)
        ->and($review->provider)->toBe('app_store')
        ->and($review->externalId)->toBe('14849938431')
        ->and($review->rating)->toBe(3)
        ->and($review->title)->toBe('Solicitation')
        ->and($review->body)->toStartWith('I enjoy FB for the most part')
        ->and(property_exists($review, 'authorDisplay'))->toBeFalse()
        ->and(json_encode(get_object_vars($review)))->not->toContain('Reviewer 1')
        ->and($review->language)->toBeNull()
        ->and($review->publishedAt->toIso8601ZuluString())->toBe('2026-11-29T14:52:17Z')
        ->and($review->publishedAt->getTimezone()->getName())->toBeIn(['UTC', '+00:00'])
        ->and($review->metadata)->toBe(['app_version' => '588.1', 'vote_sum' => 0, 'vote_count' => 0]);
});

it('normalizes every entry on a recorded page', function (string $fixture) {
    $normalizer = new AppStoreNormalizer;
    $reviews = array_map(
        fn (array $entry) => $normalizer->normalize($entry, usRef()),
        appStoreFixtureJson($fixture)['feed']['entry'],
    );

    expect($reviews)->toHaveCount(50)
        ->and(collect($reviews)->pluck('externalId')->unique())->toHaveCount(50)
        ->and(json_encode(array_map('get_object_vars', $reviews)))->not->toContain('Reviewer ');
})->with(['feed-us-page-1', 'feed-us-page-10', 'feed-gb-page-1']);

it('reads a page whose single review is an object, not an array', function () {
    Http::fake([feedUrl(1) => appleResponse(appStoreFixture('feed-single-entry'))]);

    $provider = app(ProviderRegistry::class)->get('app_store');
    $page = $provider->fetchPage(usRef(), 1);

    expect($page->entries)->toHaveCount(1);

    $review = $provider->normalizer()->normalize($page->entries[0], usRef());

    expect($review->externalId)->toBe('14849938431')
        ->and(json_encode(get_object_vars($review)))->not->toContain('Reviewer 1');
});

it('treats an empty title as missing and needs no author', function () {
    $entry = firstUsEntry();
    $entry['title']['label'] = '';
    unset($entry['author']);

    $review = (new AppStoreNormalizer)->normalize($entry, usRef());

    expect($review->title)->toBeNull()
        ->and($review->externalId)->toBe('14849938431');
});

it('throws for an entry missing what every review needs', function (string $field, ?string $value) {
    $entry = firstUsEntry();

    if ($value === null) {
        unset($entry[$field]);
    } else {
        $entry[$field]['label'] = $value;
    }

    expect(fn () => (new AppStoreNormalizer)->normalize($entry, usRef()))
        ->toThrow(UnnormalizableReview::class);
})->with([
    'no id' => ['id', null],
    'no rating' => ['im:rating', null],
    'rating out of range' => ['im:rating', '7'],
    'no body' => ['content', null],
    'blank body' => ['content', '   '],
    'no date' => ['updated', null],
    'bad date' => ['updated', 'yesterday-ish'],
]);
