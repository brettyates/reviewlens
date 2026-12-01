<?php

use App\Http\Middleware\BlockBots;
use Illuminate\Support\Facades\Http;

// Headless Chromium's user agent says "HeadlessChrome", which BlockBots rightly rejects;
// the bot filter has its own tests. Here the browser stands in for an analyst.
beforeEach(fn () => $this->withoutMiddleware(BlockBots::class));

/**
 * The bounding box of the first element matching the selector, once the bar has
 * finished moving (a resize changes 50dvh, which the bar animates to).
 *
 * @return array{top: float, bottom: float, left: float, right: float}
 */
function box(mixed $page, string $selector): array
{
    return $page->script('async () => { const bar = document.querySelector(\'[data-testid="lens-bar"]\'); await Promise.all(bar.getAnimations().map((a) => a.finished)); const r = document.querySelector('.json_encode($selector).').getBoundingClientRect(); return { top: r.top, bottom: r.bottom, left: r.left, right: r.right }; }');
}

it('centres the search bar on first load, with Go on its right and History below', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $page = visit('/')->resize($width, $height);

    $page->assertNoSmoke()
        ->assertVisible('#url')
        ->assertAttribute('#url', 'placeholder', 'Paste an App Store link or app ID')
        ->assertVisible('button[type="submit"]')
        ->assertSeeIn('button[type="submit"]', 'Go')
        ->assertSee('History')
        ->assertMissing('#country')
        ->assertAttribute('[data-testid="lens-bar"]', 'data-docked', 'false');

    $input = box($page, '#url');
    $go = box($page, 'button[type="submit"]');
    $history = box($page, 'button:has(svg.lucide-history)');
    $inputCentre = ($input['top'] + $input['bottom']) / 2;

    expect(abs($inputCentre - $height / 2))->toBeLessThanOrEqual($height * 0.1)
        ->and(abs($go['top'] - $input['top']))->toBeLessThanOrEqual(2)
        ->and($go['left'])->toBeGreaterThan($input['right'] - 1)
        ->and($history['top'])->toBeGreaterThan($input['bottom']);

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "home-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('shows the storefront select only when the input names no storefront', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $page = visit('/')->resize($width, $height);

    $page->fill('#url', 'https://apps.apple.com/us/app/facebook/id284882215')
        ->assertMissing('#country')
        ->fill('#url', '284882215')
        ->assertVisible('#country')
        ->assertValue('#country', 'us')
        ->fill('#url', 'https://apps.apple.com/app/id284882215')
        ->assertVisible('#country')
        ->fill('#url', 'https://apps.apple.com/gb/app/facebook/id284882215')
        ->assertMissing('#country');

    $page->fill('#url', 'id284882215');
    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "home-storefront-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('shows a validation error under the input and keeps the bar centred', function () {
    Http::fake();

    $page = visit('/');

    $page->fill('#url', 'facebook')
        ->press('Go')
        ->waitForText('Paste an App Store link or app ID.')
        ->assertAttribute('[data-testid="lens-bar"]', 'data-docked', 'false')
        ->assertAttribute('#url', 'aria-invalid', 'true')
        ->assertNoJavaScriptErrors();

    Http::assertNothingSent();
});
