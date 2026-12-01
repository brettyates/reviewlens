<?php

use App\Jobs\IngestReviews;
use App\Models\Subject;
use App\Reviews\Data\SubjectRef;
use App\Reviews\Exceptions\ProviderUnavailable;
use App\Reviews\Providers\AppStore\AppStoreGate;
use App\Reviews\Providers\AppStore\AppStoreProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function () {
    config(['reviews.app_store.request_spacing_ms' => 2000]);
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);
});

/**
 * Fakes Apple and records the (fake) clock time of every request that reaches it.
 */
function recordAppleRequests(array $responses = []): ArrayObject
{
    $sentAt = new ArrayObject;

    Http::fake(function (Request $request) use ($sentAt, &$responses) {
        $sentAt[] = now()->getTimestampMs();

        return array_shift($responses) ?? appleResponse(appStoreFixture('feed-us-page-1'));
    });

    return $sentAt;
}

function gateRef(): SubjectRef
{
    return new SubjectRef('app_store', '284882215', 'us');
}

/**
 * @param  list<int>  $times
 * @return list<int>
 */
function gaps(array $times): array
{
    return array_map(fn (int $i) => $times[$i] - $times[$i - 1], range(1, count($times) - 1));
}

it('spaces Apple requests at least 2 seconds apart, so never more than 30 a minute', function () {
    $sentAt = recordAppleRequests();
    $provider = new AppStoreProvider;

    foreach (range(1, 25) as $i) {
        $provider->fetchPage(gateRef(), ($i % 10) + 1);
    }

    $times = $sentAt->getArrayCopy();
    $perMinute = max(array_map(
        fn (int $start) => count(array_filter($times, fn (int $t) => $t >= $start && $t < $start + 60_000)),
        $times,
    ));

    expect($times)->toHaveCount(25)
        ->and(min(gaps($times)))->toBeGreaterThanOrEqual(2000)
        ->and($perMinute)->toBeLessThanOrEqual(30);
});

it('shares one gate between separate clients, as across ingestions and processes', function () {
    $sentAt = recordAppleRequests();
    $first = new AppStoreProvider;
    $second = new AppStoreProvider;

    foreach (range(1, 6) as $i) {
        ($i % 2 === 0 ? $first : $second)->fetchPage(gateRef(), $i);
    }

    expect($sentAt->getArrayCopy())->toHaveCount(6)
        ->and(min(gaps($sentAt->getArrayCopy())))->toBeGreaterThanOrEqual(2000);
});

it('makes a retry after a 429 wait for the gate too', function () {
    $sentAt = recordAppleRequests([appleResponse('slow down', 429), appleResponse(appStoreFixture('feed-us-page-1'))]);

    (new AppStoreProvider)->fetchPage(gateRef(), 1);

    expect($sentAt->getArrayCopy())->toHaveCount(2)
        ->and(gaps($sentAt->getArrayCopy())[0])->toBeGreaterThanOrEqual(2000);
});

it('makes a feed page wait as long as it takes', function () {
    Cache::store('database')->put('app_store:gate:next_at', now()->getTimestampMs() + 20_000, 60);
    $sentAt = recordAppleRequests();
    $before = now()->getTimestampMs();

    (new AppStoreProvider)->fetchPage(gateRef(), 1);

    expect($sentAt->getArrayCopy()[0] - $before)->toBeGreaterThanOrEqual(20_000);
});

it('gives up on a lookup after 5 seconds and sends nothing', function () {
    Cache::store('database')->put('app_store:gate:next_at', now()->getTimestampMs() + 6_000, 60);
    $sentAt = recordAppleRequests();

    expect(fn () => (new AppStoreProvider)->lookup(gateRef()))
        ->toThrow(ProviderUnavailable::class, AppStoreGate::BUSY);

    Http::assertNothingSent();
});

it('gives up on a lookup while another process holds the gate lock', function () {
    $lock = Cache::store('database')->lock('app_store:gate', 10);
    expect($lock->get())->toBeTrue();
    $sentAt = recordAppleRequests();

    expect(fn () => (new AppStoreProvider)->lookup(gateRef()))
        ->toThrow(ProviderUnavailable::class, AppStoreGate::BUSY);

    Http::assertNothingSent();
    $lock->release();
});

it('shows a busy gate on the home form as a friendly error and queues nothing', function () {
    Queue::fake();
    Cache::store('database')->put('app_store:gate:next_at', now()->getTimestampMs() + 30_000, 60);
    $sentAt = recordAppleRequests();

    $this->withHeader('User-Agent', CHROME_UA)
        ->post(route('ingestions.store'), ['url' => 'https://apps.apple.com/us/app/facebook/id284882215'])
        ->assertSessionHasErrors(['url' => AppStoreGate::BUSY]);

    expect(Subject::count())->toBe(0);
    Queue::assertNotPushed(IngestReviews::class);
    Http::assertNothingSent();
});

it('is off when the spacing is 0', function () {
    config(['reviews.app_store.request_spacing_ms' => 0]);
    $sentAt = recordAppleRequests();
    $provider = new AppStoreProvider;

    $provider->fetchPage(gateRef(), 1);
    $provider->fetchPage(gateRef(), 2);

    Sleep::assertNeverSlept();
    expect(Cache::store('database')->get('app_store:gate:next_at'))->toBeNull();
});

it('gives an ingestion job enough time for a gated run', function () {
    expect((new ReflectionClass(IngestReviews::class))->getProperty('timeout')->getDefaultValue())
        ->toBeGreaterThanOrEqual(300)
        ->toBeLessThan((int) config('queue.connections.database.retry_after'));
});
