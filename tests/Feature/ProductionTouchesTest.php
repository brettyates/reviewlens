<?php

use App\Http\Middleware\SecurityHeaders;
use App\Logging\RedactIps;
use App\Models\Subject;
use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Phase 4 production touches: security headers, branded error pages, robots.txt and
 * IP-free logs.
 */

dataset('web pages', [
    'home' => fn () => route('home'),
    'usage' => fn () => route('usage'),
    'subject' => fn () => route('subjects.show', Subject::factory()->create()),
    'unknown page (404)' => fn () => '/no-such-page',
]);

it('sends the security headers and an enforced CSP on every web response', function (string $url) {
    $response = $this->withHeader('User-Agent', CHROME_UA)->get($url);

    $response->assertHeader('Strict-Transport-Security', 'max-age=31536000')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeaderMissing('Content-Security-Policy-Report-Only');

    $csp = (string) $response->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->toContain("style-src 'self' 'unsafe-inline'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->toContain('img-src \'self\' data: https://*.mzstatic.com')
        ->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9]{20,}'/")
        ->not->toContain("'unsafe-eval'")
        ->and(substr_count($csp, 'unsafe-inline'))->toBe(1);
})->with('web pages');

it('stamps the CSP nonce on every script tag Vite writes', function () {
    $response = $this->withHeader('User-Agent', CHROME_UA)->get(route('home'))->assertOk();

    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);
    $nonce = $match[1];
    preg_match_all('/<script\b[^>]*>/', $response->getContent(), $scripts);
    $executable = array_filter($scripts[0], fn (string $tag) => ! str_contains($tag, 'application/json'));

    expect($executable)->not->toBeEmpty()
        ->and(array_filter($executable, fn (string $tag) => ! str_contains($tag, "nonce=\"{$nonce}\"")))->toBe([]);
});

it('uses a fresh nonce on each response', function () {
    $nonce = fn () => $this->withHeader('User-Agent', CHROME_UA)->get(route('home'))->headers->get('Content-Security-Policy');

    expect($nonce())->not->toBe($nonce());
});

it('sends the policy as report-only when CSP_REPORT_ONLY is on', function () {
    config(['security.csp_report_only' => true]);

    $response = $this->withHeader('User-Agent', CHROME_UA)->get(route('home'));

    $response->assertHeaderMissing('Content-Security-Policy')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    expect((string) $response->headers->get('Content-Security-Policy-Report-Only'))->toContain("default-src 'self'");
});

it('builds the policy with the given nonce', function () {
    expect(SecurityHeaders::policy('abc123'))->toContain("script-src 'self' 'nonce-abc123'");
});

it('shows the branded 404 page for an unknown URL and an unknown subject', function (string $url) {
    $this->withHeader('User-Agent', CHROME_UA)->get($url)
        ->assertNotFound()
        ->assertHeader('Content-Type', 'text/html; charset=utf-8')
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', 404)
            ->where('message', fn (string $message) => str_starts_with($message, 'We couldn’t find that page.')));
})->with(['/no-such-page', '/subjects/999999', '/ingestions/999999']);

it('keeps JSON 404s as JSON', function () {
    $this->getJson('/no-such-page')->assertNotFound()->assertJsonStructure(['message']);
});

it('shows the branded 419 page when a form has expired', function () {
    Route::middleware('web')->post('/_test/expired', fn () => throw new TokenMismatchException);

    $this->withHeader('User-Agent', CHROME_UA)->post('/_test/expired')
        ->assertStatus(419)
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', 419)
            ->where('message', 'This page expired while it was open. Reload it and try again.'));
});

it('shows the static 500 page with no stack trace when debug is off', function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('Secret internals at /var/www/app.php'));

    $response = $this->withHeader('User-Agent', CHROME_UA)->get('/_test/boom');

    $response->assertStatus(500)
        ->assertSee('<title>Something went wrong · ReviewLens</title>', false)
        ->assertSee('Back to ReviewLens')
        ->assertDontSee('Secret internals')
        ->assertDontSee('/build/assets/', false)
        ->assertHeader('Content-Security-Policy');
});

it('shows the static 503 page during maintenance', function () {
    $this->app->maintenanceMode()->activate([]);

    try {
        $this->withHeader('User-Agent', CHROME_UA)->get(route('home'))
            ->assertStatus(503)
            ->assertSee('<title>Back in a moment · ReviewLens</title>', false)
            ->assertDontSee('/build/assets/', false);
    } finally {
        $this->app->maintenanceMode()->deactivate();
    }
});

it('asks every crawler to stay out', function () {
    $robots = (string) file_get_contents(public_path('robots.txt'));

    expect($robots)->toContain('User-agent: *')
        ->and($robots)->toMatch('/^Disallow: \/\s*$/m');
});

it('redacts IPv4 and IPv6 addresses from log messages and context', function () {
    $path = storage_path('logs/redact-test.log');
    @unlink($path);
    config(['logging.channels.redact_test' => ['driver' => 'single', 'path' => $path]]);
    (new AppServiceProvider($this->app))->register();

    Log::channel('redact_test')->warning('Blocked 203.0.113.42 and 2001:db8::8a2e:370:7334 at 14:52:17 in Cache::store', [
        'ip' => '198.51.100.7',
        'nested' => ['forwarded' => 'fe80::1, 192.0.2.1'],
        'version' => '588.1',
    ]);

    $log = (string) file_get_contents($path);
    @unlink($path);

    expect($log)->not->toContain('203.0.113.42')
        ->not->toContain('2001:db8')
        ->not->toContain('198.51.100.7')
        ->not->toContain('fe80::1')
        ->not->toContain('192.0.2.1')
        ->toContain('Blocked [ip] and [ip] at 14:52:17 in Cache::store')
        ->toContain('588.1');
});

it('taps every configured log channel with the redactor', function () {
    foreach (array_keys(config('logging.channels')) as $channel) {
        expect(config("logging.channels.{$channel}.tap"))->toContain(RedactIps::class);
    }
});

it('redacts the full eight-group IPv6 form but leaves times and version numbers', function () {
    expect(RedactIps::redact('from 2001:0db8:85a3:0000:0000:8a2e:0370:7334 ok'))->toBe('from [ip] ok')
        ->and(RedactIps::redact('at 2026-11-29T14:52:17Z, v1.2.3'))->toBe('at 2026-11-29T14:52:17Z, v1.2.3')
        ->and(RedactIps::redact('localhost ::1'))->toBe('localhost [ip]');
});

it('stores no session row (and so no IP) for a visit with cookie sessions', function () {
    config(['session.driver' => 'cookie']);

    $this->withHeader('User-Agent', CHROME_UA)->get(route('home'))->assertOk();

    expect(DB::table('sessions')->count())->toBe(0);
});

it('skips the CSP while the Vite dev server runs, so HMR keeps working', function () {
    $hot = storage_path('framework/testing-vite-hot');
    file_put_contents($hot, 'http://localhost:5173');
    Vite::useHotFile($hot);

    try {
        $response = (new SecurityHeaders)->handle(Request::create('/'), fn () => new Response('ok'));
    } finally {
        @unlink($hot);
    }

    expect($response->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($response->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse()
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});
