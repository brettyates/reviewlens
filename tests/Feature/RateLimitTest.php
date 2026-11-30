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

it('allows five ingestions an hour per IP and answers the sixth with a 429 page', function () {
    foreach (range(1, 5) as $n) {
        ingestFrom('203.0.113.5', (string) (1000 + $n))->assertRedirect();
    }

    ingestFrom('203.0.113.5', '2000')
        ->assertStatus(429)
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', 429)
            ->where('message', fn (string $message) => str_starts_with($message, 'Too many requests. Try again in ')));

    expect(Subject::count())->toBe(5);
});

it('limits by the client IP behind the proxy, not the proxy', function () {
    foreach (range(1, 5) as $n) {
        ingestFrom('203.0.113.5', (string) (1000 + $n))->assertRedirect();
    }

    ingestFrom('203.0.113.5', '2000')->assertStatus(429);
    ingestFrom('198.51.100.7', '2001')->assertRedirect();
});

it('resets the hourly limit after an hour', function () {
    foreach (range(1, 5) as $n) {
        ingestFrom('203.0.113.5', (string) (1000 + $n))->assertRedirect();
    }

    $this->travel(61)->minutes();

    ingestFrom('203.0.113.5', '2000')->assertRedirect();
});

it('limits refreshing a subject to once per 10 minutes, counting a re-submit as a refresh', function () {
    ingestFrom('203.0.113.5', '284882215')->assertRedirect();
    $subject = Subject::sole();

    // Re-submitting the saved app from the home page is a refresh.
    ingestFrom('203.0.113.9', '284882215')
        ->assertStatus(429)
        ->assertInertia(fn (Assert $page) => $page->component('error')->where('message', 'Too many requests. Try again in 10 minutes.'));

    $refresh = fn (string $ip) => $this->withHeaders(['User-Agent' => CHROME_UA, 'X-Forwarded-For' => $ip])
        ->post(route('subjects.refresh', $subject));

    $refresh('198.51.100.7')->assertStatus(429);

    $this->travel(11)->minutes();

    $refresh('198.51.100.7')->assertRedirect();
    $refresh('198.51.100.8')->assertStatus(429);

    $this->travel(11)->minutes();

    ingestFrom('192.0.2.1', '284882215')->assertRedirect();
});

it('keys the per-IP limit on a hash, never the raw IP', function () {
    ingestFrom('203.0.113.5', '1001')->assertRedirect();

    $store = app('cache')->store()->getStore();
    $keys = array_keys((fn () => $this->storage)->call($store));

    expect($keys)->not->toBeEmpty()
        ->and(implode(' ', $keys))->not->toContain('203.0.113.5');
});
