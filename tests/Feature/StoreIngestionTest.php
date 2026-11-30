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

    $response->assertRedirect(route('ingestions.show', $ingestion));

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
        ->assertSessionHasErrors(['url' => 'Paste an App Store app link.']);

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

it('redirects a second submit to the ingestion already running', function () {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    $url = 'https://apps.apple.com/us/app/facebook/id284882215';

    submitIngestion(['url' => $url]);
    $first = Ingestion::sole();
    $first->update(['status' => IngestionStatus::Running]);

    $this->travel(11)->minutes();
    submitIngestion(['url' => $url])->assertRedirect(route('ingestions.show', $first));

    expect(Ingestion::count())->toBe(1)
        ->and(Subject::count())->toBe(1);
    Queue::assertPushed(IngestReviews::class, 1);
});

it('starts a new ingestion for a saved app once the last one finished', function () {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    $url = 'https://apps.apple.com/us/app/facebook/id284882215';

    submitIngestion(['url' => $url]);
    Ingestion::sole()->update(['status' => IngestionStatus::Succeeded]);

    $this->travel(11)->minutes();
    submitIngestion(['url' => $url])->assertRedirect();

    expect(Ingestion::count())->toBe(2)
        ->and(Subject::count())->toBe(1);
});
