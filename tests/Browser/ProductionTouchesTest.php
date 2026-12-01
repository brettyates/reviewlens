<?php

use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use Illuminate\Support\Facades\Route;

it('shows the Apple credit note on every page', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $page = visit('/')->resize($width, $height);

    // Phase 5 removed the shorter note under the home form: the footer note covers it.
    $page->assertNoSmoke()
        ->assertMissing('[data-testid="home-note"]')
        ->assertSeeIn('[data-testid="site-note"]', 'not used to train AI models')
        ->assertSeeIn('[data-testid="site-note"]', 'Reviews come from Apple’s public App Store feed')
        ->assertSeeIn('[data-testid="site-note"]', 'App Store is a trademark of Apple Inc.');

    assertNoHorizontalOverflow($page);

    $usage = visit('/usage')->resize($width, $height);
    $usage->assertNoSmoke()->assertSeeIn('[data-testid="site-note"]', 'not used to train AI models');
    assertNoHorizontalOverflow($usage);
})->with(array_keys(VIEWPORTS));

it('links the workbench, and old progress links to it, to the app’s App Store page', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $subject = Subject::factory()->create([
        'name' => 'An Extraordinarily Long App Name That Keeps Going '.str_repeat('Unbreakable', 8),
        'external_id' => '284882215',
        'locale' => 'gb',
    ]);
    Review::factory()->count(3)->for($subject)->create();
    $ingestion = Ingestion::factory()->for($subject)->succeeded(3)->create();
    $href = 'https://apps.apple.com/gb/app/id284882215';

    $page = visit(route('subjects.show', $subject, false))->resize($width, $height)->refresh();

    $page->assertNoSmoke()
        ->assertSeeIn('[data-testid="store-link"]', 'View on the App Store')
        ->assertAttribute('[data-testid="store-link"]', 'href', $href)
        ->assertAttribute('[data-testid="store-link"]', 'target', '_blank')
        ->assertAttribute('[data-testid="store-link"]', 'rel', 'noopener noreferrer')
        ->assertVisible('[data-testid="site-note"]');
    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "subject-store-link-{$viewport}");

    // The progress page is gone; its old URL redirects to the workbench.
    // Refresh after resizing so the charts lay out at the new width (as in ChatTest).
    $progress = visit(route('ingestions.show', $ingestion, false))->resize($width, $height)->refresh();
    $progress->assertNoSmoke()->assertAttribute('[data-testid="store-link"]', 'href', $href);
    assertNoHorizontalOverflow($progress);
})->with(array_keys(VIEWPORTS));

it('shows the branded 404 page', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $page = visit('/no-such-page-'.str_repeat('averylongpathsegment', 6))->resize($width, $height);

    $page->assertSee('Page not found')
        ->assertSee('Error 404')
        ->assertSee('Back to ReviewLens')
        ->assertVisible('[data-testid="site-note"]')
        ->assertNoJavaScriptErrors();
    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "error-404-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('shows the static 500 page without the app bundle', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    config(['app.debug' => false]);
    Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('Secret internals'));

    $page = visit('/_test/boom')->resize($width, $height);

    $page->assertSee('Something went wrong')
        ->assertSee('Error 500')
        ->assertSee('Back to ReviewLens')
        ->assertDontSee('Secret internals')
        ->assertNoJavaScriptErrors();
    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "error-500-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('enforces the CSP: an inline script without the nonce never runs', function () {
    $page = visit('/');

    $page->assertNoSmoke()->assertVisible('#url');

    $ran = $page->script(<<<'JS'
        () => {
            const script = document.createElement('script');
            script.textContent = 'window.__cspBreach = true';
            document.head.appendChild(script);
            return window.__cspBreach === true;
        }
        JS);

    expect($ran)->toBeFalse();
});
