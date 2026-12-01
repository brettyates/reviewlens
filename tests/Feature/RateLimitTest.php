<?php

use App\Models\Subject;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
});

function ingestFrom(string $ip, string $appId): TestResponse
{
    return test()
        ->withHeaders(['User-Agent' => CHROME_UA, 'X-Forwarded-For' => $ip])
        ->post(route('ingestions.store'), ['url' => "https://apps.apple.com/us/app/x/id{$appId}"]);
}

it('defaults to 30 ingestions an hour per IP, 20 questions, and one refresh per app per 2 minutes', function () {
    expect(config('security.ingest_per_hour'))->toBe(30)
        ->and(config('security.ask_per_hour'))->toBe(20)
        ->and(config('security.subject_refresh_seconds'))->toBe(120);
});

it('allows 30 ingestions an hour per IP and answers the 31st with a 429 page', function () {
    foreach (range(1, 30) as $n) {
        ingestFrom('203.0.113.5', (string) (1000 + $n))->assertRedirect();
    }

    ingestFrom('203.0.113.5', '2000')
        ->assertStatus(429)
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', 429)
            ->where('message', fn (string $message) => str_starts_with($message, 'Too many requests. Try again in ')));

    expect(Subject::count())->toBe(30);
});

it('reads the hourly ingestion limit from config', function () {
    config(['security.ingest_per_hour' => 2]);

    ingestFrom('203.0.113.5', '1001')->assertRedirect();
    ingestFrom('203.0.113.5', '1002')->assertRedirect();
    ingestFrom('203.0.113.5', '1003')->assertStatus(429);
});

it('limits by the client IP behind the proxy, not the proxy', function () {
    foreach (range(1, 30) as $n) {
        ingestFrom('203.0.113.5', (string) (1000 + $n))->assertRedirect();
    }

    ingestFrom('203.0.113.5', '2000')->assertStatus(429);
    ingestFrom('198.51.100.7', '2001')->assertRedirect();
});

it('resets the hourly limit after an hour', function () {
    foreach (range(1, 30) as $n) {
        ingestFrom('203.0.113.5', (string) (1000 + $n))->assertRedirect();
    }

    $this->travel(61)->minutes();

    ingestFrom('203.0.113.5', '2000')->assertRedirect();
});

it('limits refreshing a subject to once per 2 minutes', function () {
    ingestFrom('203.0.113.5', '284882215')->assertRedirect();
    $subject = Subject::sole();

    $refresh = fn (string $ip) => $this->withHeaders(['User-Agent' => CHROME_UA, 'X-Forwarded-For' => $ip])
        ->post(route('subjects.refresh', $subject));

    $refresh('198.51.100.7')
        ->assertStatus(429)
        ->assertInertia(fn (Assert $page) => $page->component('error')->where('message', 'Too many requests. Try again in 2 minutes.'));

    $this->travel(121)->seconds();

    $refresh('198.51.100.7')->assertRedirect();
    $refresh('198.51.100.8')->assertStatus(429);

    $this->travel(121)->seconds();

    $refresh('192.0.2.1')->assertRedirect();
});

it('opens a saved app on re-submit without using either limit', function () {
    config(['security.ingest_per_hour' => 2]);
    ingestFrom('203.0.113.5', '284882215')->assertRedirect();
    $subject = Subject::sole();

    // Right away, and well past the per-IP limit: each re-submit just opens the app.
    foreach (range(1, 5) as $n) {
        ingestFrom('203.0.113.5', '284882215')->assertRedirect(route('subjects.show', $subject));
    }

    expect($subject->ingestions()->count())->toBe(1);

    // The per-IP limit still has one new app left, and then stops.
    ingestFrom('203.0.113.5', '1001')->assertRedirect();
    ingestFrom('203.0.113.5', '1002')->assertStatus(429);
});

it('keys the per-IP limit on a hash, never the raw IP', function () {
    ingestFrom('203.0.113.5', '1001')->assertRedirect();

    $store = app('cache')->store()->getStore();
    $keys = array_keys((fn () => $this->storage)->call($store));

    expect($keys)->not->toBeEmpty()
        ->and(implode(' ', $keys))->not->toContain('203.0.113.5');
});
