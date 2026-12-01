<?php

use App\Enums\IngestionStatus;
use App\Jobs\IngestReviews;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();

    $this->subject = Subject::factory()->create(['external_id' => '284882215', 'locale' => 'us']);
});

function runIngestion(Subject $subject): Ingestion
{
    $ingestion = $subject->ingestions()->create();
    IngestReviews::dispatchSync($ingestion);

    return $ingestion->fresh();
}

function fakeThreePages(?array $pageOne = null): void
{
    Http::fake([
        feedUrl(1) => appleResponse($pageOne ?? appStoreFixture('feed-us-page-1')),
        feedUrl(2) => appleResponse(appStoreFixture('feed-us-page-10')),
        feedUrl(3) => appleResponse(appStoreFixture('feed-no-entries')),
    ]);
}

it('stores normalized reviews and stops at the first empty page', function () {
    fakeThreePages();

    $ingestion = runIngestion($this->subject);

    expect($ingestion->status)->toBe(IngestionStatus::Succeeded)
        ->and($ingestion->pages_fetched)->toBe(3)
        ->and($ingestion->reviews_seen)->toBe(100)
        ->and($ingestion->reviews_new)->toBe(100)
        ->and($ingestion->reviews_duplicate)->toBe(0)
        ->and($ingestion->reviews_updated)->toBe(0)
        ->and($ingestion->error)->toBeNull()
        ->and($ingestion->started_at)->not->toBeNull()
        ->and($ingestion->finished_at)->not->toBeNull()
        ->and($this->subject->fresh()->last_ingested_at)->not->toBeNull()
        ->and($this->subject->reviews()->count())->toBe(100);

    $review = Review::where('external_id', '14849938431')->sole();
    expect($review->subject_id)->toBe($this->subject->id)
        ->and($review->rating)->toBe(3)
        ->and($review->title)->toBe('Solicitation')
        ->and(Schema::hasColumn('reviews', 'author_display'))->toBeFalse()
        ->and(json_encode(Review::all()->toArray()))->not->toContain('Reviewer ')
        ->and($review->published_at->toIso8601ZuluString())->toBe('2026-11-29T14:52:17Z')
        ->and($review->metadata)->toEqualCanonicalizing(['app_version' => '588.1', 'vote_sum' => 0, 'vote_count' => 0]);

    Http::assertSentCount(3);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/page=4/'));
    Http::assertSent(fn (Request $request) => $request->hasHeader('User-Agent', 'ReviewLens/1.0 (+https://reviewlens.brettyates.com)')
        && str_starts_with($request->url(), 'https://itunes.apple.com/us/rss/customerreviews/'));
    Sleep::assertSleptTimes(2);
});

it('stops after page 10 and never asks for page 11', function () {
    $fakes = [];
    foreach (range(1, 9) as $page) {
        $fakes[feedUrl($page)] = appleResponse(appStoreFixture('feed-us-page-1'));
    }
    $fakes[feedUrl(10)] = appleResponse(appStoreFixture('feed-us-page-10'));
    $fakes['*'] = appleResponse('CustomerReviews RSS page depth is limited to 10', 400);
    Http::fake($fakes);

    $ingestion = runIngestion($this->subject);

    expect($ingestion->status)->toBe(IngestionStatus::Succeeded)
        ->and($ingestion->pages_fetched)->toBe(10)
        ->and($ingestion->reviews_seen)->toBe(500)
        ->and($ingestion->reviews_new)->toBe(100)
        ->and($ingestion->reviews_duplicate)->toBe(400);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/page=11/'));
    Sleep::assertSleptTimes(9);
});

it('counts a re-run as duplicates and adds no rows', function () {
    fakeThreePages();
    runIngestion($this->subject);

    $second = runIngestion($this->subject);

    expect($this->subject->reviews()->count())->toBe(100)
        ->and($second->status)->toBe(IngestionStatus::Succeeded)
        ->and($second->reviews_seen)->toBe(100)
        ->and($second->reviews_new)->toBe(0)
        ->and($second->reviews_duplicate)->toBe(100)
        ->and($second->reviews_updated)->toBe(0);
});

it('updates a review whose content changed since the last run', function () {
    fakeThreePages();
    runIngestion($this->subject);

    $edited = appStoreFixtureJson('feed-us-page-1');
    $edited['feed']['entry'][0]['content']['label'] = 'Edited: much better now.';
    $edited['feed']['entry'][0]['im:rating']['label'] = '5';

    Http::swap(new Factory);
    Http::preventStrayRequests();
    fakeThreePages($edited);

    $second = runIngestion($this->subject);

    $review = Review::where('external_id', '14849938431')->sole();

    expect($review->body)->toBe('Edited: much better now.')
        ->and($review->rating)->toBe(5)
        ->and($this->subject->reviews()->count())->toBe(100)
        ->and($second->reviews_new)->toBe(0)
        ->and($second->reviews_duplicate)->toBe(100)
        ->and($second->reviews_updated)->toBe(1);
});

it('marks the ingestion failed when a page keeps failing, keeping earlier pages', function () {
    Http::fake([
        feedUrl(1) => appleResponse(appStoreFixture('feed-us-page-1')),
        feedUrl(2) => appleResponse('Service Unavailable', 500),
    ]);

    $ingestion = runIngestion($this->subject);

    expect($ingestion->status)->toBe(IngestionStatus::Failed)
        ->and($ingestion->error)->toBe('The App Store returned HTTP 500 for page 2 of the review feed. Try again later.')
        ->and($ingestion->finished_at)->not->toBeNull()
        ->and($ingestion->pages_fetched)->toBe(2)
        ->and($ingestion->reviews_new)->toBe(50)
        ->and($this->subject->reviews()->count())->toBe(50)
        ->and($this->subject->fresh()->last_ingested_at)->toBeNull();

    // One request for page 1, then page 2 tried three times (two retries).
    Http::assertSentCount(4);
});

it('retries a throttled page and succeeds', function () {
    Http::fake([
        feedUrl(1) => Http::sequence()
            ->push('Too Many Requests', 429)
            ->push(appStoreFixture('feed-us-page-1'), 200, ['Content-Type' => 'text/javascript; charset=UTF-8']),
        feedUrl(2) => appleResponse(appStoreFixture('feed-no-entries')),
    ]);

    $ingestion = runIngestion($this->subject);

    expect($ingestion->status)->toBe(IngestionStatus::Succeeded)
        ->and($ingestion->pages_fetched)->toBe(2)
        ->and($ingestion->reviews_new)->toBe(50);

    Http::assertSentCount(3);
});

it('skips an entry it cannot normalize and keeps going', function () {
    $page = appStoreFixtureJson('feed-us-page-1');
    unset($page['feed']['entry'][3]['content']);

    Http::fake([
        feedUrl(1) => appleResponse($page),
        feedUrl(2) => appleResponse(appStoreFixture('feed-no-entries')),
    ]);

    $ingestion = runIngestion($this->subject);

    expect($ingestion->status)->toBe(IngestionStatus::Succeeded)
        ->and($ingestion->reviews_new)->toBe(49);
});

it('marks the ingestion failed when the job dies unexpectedly', function () {
    $ingestion = $this->subject->ingestions()->create(['status' => IngestionStatus::Running]);

    (new IngestReviews($ingestion))->failed(new RuntimeException('Job timed out'));

    expect($ingestion->fresh()->status)->toBe(IngestionStatus::Failed)
        ->and($ingestion->fresh()->error)->toBe('The ingestion stopped unexpectedly. Try refreshing.')
        ->and($ingestion->fresh()->finished_at)->not->toBeNull();
});
