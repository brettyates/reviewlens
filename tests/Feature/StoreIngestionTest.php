<?php

use App\Enums\IngestionStatus;
use App\Jobs\IngestReviews;
use App\Models\Ingestion;
use App\Models\Subject;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Queue::fake();
    Sleep::fake();
});

function submitIngestion(array $data): TestResponse
{
    return test()->withHeader('User-Agent', CHROME_UA)->post(route('ingestions.store'), $data);
}

it('looks the app up, saves it and queues an ingestion', function () {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);

    $response = submitIngestion(['url' => 'https://apps.apple.com/us/app/facebook/id284882215']);

    $subject = Subject::sole();
    $ingestion = Ingestion::sole();

    $response->assertRedirect(route('subjects.show', $subject));

    expect($subject->provider)->toBe('app_store')
        ->and($subject->external_id)->toBe('284882215')
        ->and($subject->locale)->toBe('us')
        ->and($subject->kind->value)->toBe('app')
        ->and($subject->name)->toBe('Facebook')
        ->and($subject->icon_url)->toStartWith('https://is1-ssl.mzstatic.com/')
        ->and($subject->average_rating)->toBe(4.5277)
        ->and($subject->rating_count)->toBe(29404107)
        ->and($subject->metadata)->toMatchArray([
            'developer' => 'Meta Platforms, Inc.',
            'genre' => 'Social Networking',
            'current_version' => '588.1',
        ])
        ->and($ingestion->status)->toBe(IngestionStatus::Queued);

    Queue::assertPushed(IngestReviews::class, fn (IngestReviews $job) => $job->ingestion->is($ingestion));
    Http::assertSent(fn (Request $request) => $request->url() === 'https://itunes.apple.com/lookup?id=284882215&country=us');
});

it('uses the picked storefront, else the one in the URL, else US', function (string $url, ?string $country, string $expected) {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture($expected === 'gb' ? 'lookup-gb' : 'lookup-us'))]);

    submitIngestion(['url' => $url, 'country' => $country])->assertRedirect();

    expect(Subject::sole()->locale)->toBe($expected);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), "country={$expected}"));
})->with([
    'picked beats URL' => ['https://apps.apple.com/us/app/facebook/id284882215', 'gb', 'gb'],
    'URL storefront' => ['https://apps.apple.com/gb/app/facebook/id284882215', null, 'gb'],
    'default US' => ['https://apps.apple.com/app/id284882215', '', 'us'],
]);

it('ingests a bare app ID: US unless a storefront is picked', function (string $url, ?string $country, string $expected) {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture($expected === 'gb' ? 'lookup-gb' : 'lookup-us'))]);

    $response = submitIngestion(['url' => $url, 'country' => $country]);

    $subject = Subject::sole();
    $response->assertRedirect(route('subjects.show', $subject));

    expect($subject->external_id)->toBe('284882215')
        ->and($subject->locale)->toBe($expected)
        ->and(Ingestion::sole()->status)->toBe(IngestionStatus::Queued);
    Http::assertSent(fn (Request $request) => $request->url() === "https://itunes.apple.com/lookup?id=284882215&country={$expected}");
})->with([
    'bare ID, no storefront' => ['284882215', null, 'us'],
    'bare ID, storefront picked' => ['284882215', 'gb', 'gb'],
    'id-prefixed, padded' => [' id284882215 ', '', 'us'],
]);

it('rejects input that is neither a link nor an app ID without calling Apple', function (string $url) {
    Http::fake();

    submitIngestion(['url' => $url])
        ->assertSessionHasErrors(['url' => 'Paste an App Store link or app ID.']);

    Http::assertNothingSent();
})->with(['0', '12ab', 'facebook']);

it('rejects an unknown app ID with a validation error and queues nothing', function () {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-empty'))]);

    submitIngestion(['url' => 'https://apps.apple.com/us/app/nothing/id1'])
        ->assertSessionHasErrors(['url' => 'App not found in the United States App Store.']);

    expect(Subject::count())->toBe(0)
        ->and(Ingestion::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('rejects a link from another host without calling Apple', function (string $url) {
    Http::fake();

    submitIngestion(['url' => $url])
        ->assertSessionHasErrors(['url' => 'Paste an App Store link or app ID.']);

    expect(Subject::count())->toBe(0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
})->with([
    'https://play.google.com/store/apps/details?id=com.facebook.katana',
    'https://apps.apple.com.evil.example/us/app/x/id284882215',
    'http://169.254.169.254/latest/meta-data/id1',
]);

it('validates the storefront and requires a URL', function () {
    Http::fake();

    submitIngestion(['url' => '', 'country' => 'zz'])
        ->assertSessionHasErrors(['url', 'country']);

    Http::assertNothingSent();
});

it('shows an outage as a validation error rather than a crash', function () {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse('oops', 503)]);

    submitIngestion(['url' => 'https://apps.apple.com/us/app/facebook/id284882215'])
        ->assertSessionHasErrors(['url' => 'The App Store returned HTTP 503 for the app lookup. Try again later.']);

    expect(Subject::count())->toBe(0);
    Http::assertSentCount(3);
});

it('redirects a second submit to the workbench, leaving the running ingestion alone', function () {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    $url = 'https://apps.apple.com/us/app/facebook/id284882215';

    submitIngestion(['url' => $url]);
    $first = Ingestion::sole();
    $first->update(['status' => IngestionStatus::Running]);

    submitIngestion(['url' => $url])->assertRedirect(route('subjects.show', $first->subject_id));

    expect(Ingestion::count())->toBe(1)
        ->and(Subject::count())->toBe(1);
    Queue::assertPushed(IngestReviews::class, 1);
    Http::assertSentCount(1);
});

// Phase 5 (Brett, round 3): a saved app opens like a History pick; only the workbench's
// Refresh reviews re-ingests. This replaced "starts a new ingestion for a saved app once
// the last one finished".
it('opens a saved app without a lookup or a new ingestion, by link, ID or picked storefront', function (array $input) {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-gb'))]);
    $subject = Subject::factory()->create(['external_id' => '284882215', 'locale' => 'gb', 'name' => 'Saved name']);
    Ingestion::factory()->for($subject)->succeeded()->create();

    submitIngestion($input)->assertRedirect(route('subjects.show', $subject));

    expect(Ingestion::count())->toBe(1)
        ->and(Subject::count())->toBe(1)
        ->and($subject->fresh()->name)->toBe('Saved name');
    Http::assertNothingSent();
    Queue::assertNothingPushed();
})->with([
    'link with storefront' => [['url' => 'https://apps.apple.com/gb/app/facebook/id284882215']],
    'bare ID + storefront' => [['url' => '284882215', 'country' => 'gb']],
    'picked storefront beats the link' => [['url' => 'https://apps.apple.com/us/app/facebook/id284882215', 'country' => 'gb']],
]);

it('treats the same app in another storefront as a new subject', function () {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    Subject::factory()->create(['external_id' => '284882215', 'locale' => 'gb']);

    submitIngestion(['url' => '284882215'])->assertRedirect();

    expect(Subject::where('locale', 'us')->count())->toBe(1)
        ->and(Ingestion::count())->toBe(1);
    Queue::assertPushed(IngestReviews::class, 1);
});
