<?php

use App\Models\Ingestion;
use App\Models\Subject;
use App\Support\BotFilter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
});

dataset('bot user agents', [
    'Googlebot' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
    'AhrefsBot' => 'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)',
    'Chrome above the ceiling' => fn () => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/'
        .(BotFilter::chromeVersionCeiling() + 1).'.0.0.0 Safari/537.36',
    'empty' => '',
    'curl' => 'curl/8.7.1',
    'python-requests' => 'python-requests/2.32.3',
]);

it('turns bots away from ingestion with a 403 and saves nothing', function (string $userAgent) {
    $this->withHeader('User-Agent', $userAgent)
        ->post(route('ingestions.store'), ['url' => 'https://apps.apple.com/us/app/facebook/id284882215'])
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', 403)
            ->where('message', "Automated requests aren't allowed."));

    expect(Subject::count())->toBe(0)
        ->and(Ingestion::count())->toBe(0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
})->with('bot user agents');

it('turns bots away from refresh', function (string $userAgent) {
    $subject = Subject::factory()->create();

    $this->withHeader('User-Agent', $userAgent)
        ->post(route('subjects.refresh', $subject))
        ->assertForbidden();

    expect(Ingestion::count())->toBe(0);
})->with('bot user agents');

it('lets a current real Chrome through', function () {
    $this->withHeader('User-Agent', CHROME_UA)
        ->post(route('ingestions.store'), ['url' => 'https://apps.apple.com/us/app/facebook/id284882215'])
        ->assertRedirect();

    expect(Ingestion::count())->toBe(1);
});

it('does not block reading pages', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')
        ->get(route('home'))
        ->assertOk();
});
