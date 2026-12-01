<?php

use App\Http\Middleware\BlockBots;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * The persistent shell: the start-view brand, the footer admin link, the app icon, Raleway, reduced
 * motion and the History sheet.
 */

it('shows the brand above the start-view input, and the admin link and Apple note in the footer', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $page = visit('/')->resize($width, $height);

    $page->assertNoSmoke()
        ->assertSeeIn('[data-testid="brand"]', 'ReviewLens')
        ->assertVisible('[data-testid="brand"] [data-testid="app-icon"][data-variant="light"]')
        ->assertSeeIn('footer a[href$="/usage"]', 'Admin: AI usage and costs')
        ->assertVisible('[data-testid="site-note"]');

    // The icon file loaded (public files are served by the web server, not Laravel).
    $loaded = $page->script('async () => { const imgs = [...document.querySelectorAll(\'[data-testid="app-icon"]\')]; await Promise.all(imgs.map((img) => img.decode())); return imgs.length === 2 && imgs.every((img) => img.naturalWidth > 0); }');
    expect($loaded)->toBeTrue();

    // No header bar, and no icon anywhere but the brand (one variant shown at a time);
    // the footer no longer carries the brand.
    expect($page->script('() => [...document.querySelectorAll(\'[data-testid="app-icon"]\')].filter((img) => img.checkVisibility()).length'))->toBe(1)
        ->and($page->script('() => [...document.querySelectorAll(\'[data-testid="app-icon"]\')].every((img) => img.closest(\'[data-testid="brand"]\'))'))->toBeTrue()
        ->and($page->script('() => document.querySelector(\'footer [data-testid="brand"]\') === null && !document.querySelector("footer").textContent.includes("ReviewLens")'))->toBeTrue()
        ->and($page->script('() => document.querySelector("header") === null'))->toBeTrue();

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "footer-{$viewport}");
})->with(array_keys(VIEWPORTS));

/** The src of the footer icon variant that is showing. */
function visibleIconSrc(mixed $page): string
{
    return $page->script('() => [...document.querySelectorAll(\'[data-testid="app-icon"]\')].find((img) => img.checkVisibility())?.getAttribute("src") ?? ""');
}

it('follows the OS theme until the visitor picks one', function () {
    $page = visit('/')->inDarkMode();

    expect($page->script('() => document.documentElement.classList.contains("dark")'))->toBeTrue()
        ->and(visibleIconSrc($page))->toBe('/brand/icon-dark@2x.png');
    $page->assertAttribute('[data-testid="theme-toggle"]', 'aria-label', 'Switch to light theme');
    $page->screenshot(filename: 'home-dark');

    $light = visit('/')->inLightMode();
    expect($light->script('() => document.documentElement.classList.contains("dark")'))->toBeFalse()
        ->and(visibleIconSrc($light))->toBe('/brand/icon-light@2x.png');
});

it('puts the theme toggle in the top-right corner', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $page = visit('/')->resize($width, $height);

    $box = $page->script('() => { const r = document.querySelector(\'[data-testid="theme-toggle"]\').getBoundingClientRect(); return { top: r.top, right: r.right, width: r.width }; }');

    expect($box['top'])->toBeLessThanOrEqual(16)
        ->and($width - $box['right'])->toBeLessThanOrEqual(24)
        ->and($box['width'])->toBeGreaterThanOrEqual(44);
    assertNoHorizontalOverflow($page);
})->with(array_keys(VIEWPORTS));

it('switches every themed colour with the toggle and remembers the choice', function () {
    $page = visit('/')->inLightMode();
    $colours = '() => ({ dark: document.documentElement.classList.contains("dark"), body: getComputedStyle(document.body).backgroundColor, chart: getComputedStyle(document.documentElement).getPropertyValue("--chart-5").trim(), scheme: getComputedStyle(document.documentElement).colorScheme })';

    $before = $page->script($colours);
    $page->click('[data-testid="theme-toggle"]');
    $after = $page->script($colours);

    expect($before['dark'])->toBeFalse()
        ->and($after['dark'])->toBeTrue()
        ->and($after['body'])->toBe('rgb(14, 17, 22)')
        ->and($after['body'])->not->toBe($before['body'])
        ->and($after['chart'])->not->toBe($before['chart'])
        ->and($after['scheme'])->toBe('dark')
        ->and(visibleIconSrc($page))->toBe('/brand/icon-dark@2x.png')
        ->and($page->script('() => localStorage.getItem("reviewlens-theme")'))->toBe('dark');
    $page->assertAttribute('[data-testid="theme-toggle"]', 'aria-label', 'Switch to light theme');

    // The choice beats the OS on the next load, and is already applied by the first
    // script that runs (no flash of the light theme).
    $page->refresh();
    expect($page->script('() => document.documentElement.classList.contains("dark")'))->toBeTrue()
        ->and(visibleIconSrc($page))->toBe('/brand/icon-dark@2x.png');

    $page->click('[data-testid="theme-toggle"]');
    expect($page->script('() => localStorage.getItem("reviewlens-theme")'))->toBe('light')
        ->and($page->script('() => document.documentElement.classList.contains("dark")'))->toBeFalse();
    $page->assertNoJavaScriptErrors();
});

it('applies the stored theme before the app bundle runs', function () {
    $page = visit('/')->inLightMode();
    $page->script('() => localStorage.setItem("reviewlens-theme", "dark")');
    $page->refresh();

    // The inline head script ran (CSP nonce accepted) before any module script.
    $headScript = $page->script('() => { const s = document.head.querySelector("script:not([type])"); return s !== null && s.nonce !== "" && s.compareDocumentPosition(document.head.querySelector("script[type=module]")) === Node.DOCUMENT_POSITION_FOLLOWING; }');

    expect($headScript)->toBeTrue()
        ->and($page->script('() => document.documentElement.classList.contains("dark")'))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

it('opens the admin usage page from the footer', function () {
    $page = visit('/');

    $page->click('footer a[href$="/usage"]')
        ->waitForText('Every Claude request is logged')
        ->assertAttribute('[data-testid="lens-bar"]', 'data-docked', 'true');

    expect($page->script('() => document.querySelector("h1").textContent'))->toBe('Admin: AI usage and costs')
        ->and($page->script('() => document.title'))->toStartWith('Admin: AI usage and costs');
});

it('sets the text in Raleway, self-hosted, with lining figures', function () {
    $page = visit('/');

    $page->assertNoSmoke();

    $raleway = $page->script(<<<'JS'
        async () => {
            await document.fonts.load('16px Raleway');
            await document.fonts.ready;
            return [...document.fonts].some((face) => face.family.replaceAll('"', '') === 'Raleway' && face.status === 'loaded');
        }
        JS);
    $body = $page->script('() => { const s = getComputedStyle(document.body); return { family: s.fontFamily, features: s.fontFeatureSettings }; }');

    expect($raleway)->toBeTrue()
        ->and($body['family'])->toStartWith('Raleway')
        ->and($body['features'])->toContain('lnum');
});

it('animates the bar into place, but not with reduced motion', function () {
    $duration = '() => getComputedStyle(document.querySelector(\'[data-testid="lens-bar"]\')).transitionDuration';

    expect(visit('/')->script($duration))->toBe('0.5s')
        ->and(visit('/', ['reducedMotion' => 'reduce'])->script($duration))->toBe('0s');
});

it('builds the reduced-motion rules into the CSS', function () {
    $css = implode('', array_map('file_get_contents', glob(public_path('build/assets/app-*.css')) ?: []));

    expect($css)->toContain('prefers-reduced-motion')
        ->toContain('.motion-reduce\:transition-none{transition-property:none}')
        ->toContain('.motion-reduce\:duration-0{--tw-duration:0s;transition-duration:0s}');
});

it('lists saved apps in History and opens one without re-ingesting', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    $long = Subject::factory()->create([
        'name' => 'An Extraordinarily Long App Name That Keeps Going '.str_repeat('Unbreakable', 8),
        'external_id' => '284882215',
        'locale' => 'gb',
        'last_ingested_at' => now(),
    ]);
    Review::factory()->count(3)->for($long)->create();
    Ingestion::factory()->for($long)->succeeded(3)->create();
    Subject::factory()->create(['name' => 'Short', 'updated_at' => now()->subDay()]);

    $page = visit('/')->resize($width, $height);

    $page->click('History')
        ->waitForText('Short')
        ->assertVisible('[data-testid="history-dialog"]')
        ->assertSeeIn('[data-testid="history-list"]', 'United Kingdom · 3 reviews');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "history-{$viewport}");

    $page->click('[data-testid="history-item"]:has-text("Extraordinarily")')
        ->waitForText('View on the App Store')
        ->assertValue('#url', 'https://apps.apple.com/gb/app/id284882215')
        ->assertAttribute('[data-testid="lens-bar"]', 'data-docked', 'true')
        ->assertMissing('[data-testid="history-dialog"]');

    expect($page->script('() => window.location.pathname'))->toBe(route('subjects.show', $long, false))
        ->and(Ingestion::count())->toBe(1);
})->with(array_keys(VIEWPORTS));

it('shows History as a modal centred on screen', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    Subject::factory()->create(['name' => 'Centred app']);

    $page = visit('/')->resize($width, $height);
    $page->click('History')->waitForText('Centred app');

    $box = $page->script('async () => { const el = document.querySelector(\'[data-testid="history-dialog"]\'); await Promise.all(el.getAnimations().map((a) => a.finished)); const r = el.getBoundingClientRect(); return { cx: (r.left + r.right) / 2, cy: (r.top + r.bottom) / 2, left: r.left, right: r.right }; }');

    expect(abs($box['cx'] - $width / 2))->toBeLessThanOrEqual(2)
        ->and(abs($box['cy'] - $height / 2))->toBeLessThanOrEqual(2)
        ->and($box['left'])->toBeGreaterThanOrEqual(0)
        ->and($box['right'])->toBeLessThanOrEqual($width);
    expect($page->script('() => document.querySelector(\'[data-testid="history-dialog"]\').getAttribute("role")'))->toBe('dialog');

    $page->screenshot(filename: "history-modal-{$viewport}");
})->with(array_keys(VIEWPORTS));

/**
 * The cursor the browser shows with the real mouse over the element: moves the mouse
 * there, then reads the deepest element under it (what the OS cursor comes from), so
 * anything covering the control or overriding the rule on a child shows up.
 */
function hoverCursor(mixed $page, string $selector): string
{
    $page->hover($selector);

    return $page->script('() => { const hovered = [...document.querySelectorAll(":hover")].pop(); const target = document.querySelector('.json_encode($selector).'); return target.contains(hovered) ? getComputedStyle(hovered).cursor : "covered by " + hovered.tagName + "." + hovered.className; }');
}

it('shows the pointer cursor over every button under the real mouse', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->succeeded(3)->create();

    $page = visit('/')->resize($width, $height);

    expect(hoverCursor($page, 'button:has(svg.lucide-history)'))->toBe('pointer')
        ->and(hoverCursor($page, 'button[type="submit"]'))->toBe('pointer')
        ->and(hoverCursor($page, '[data-testid="theme-toggle"]'))->toBe('pointer')
        ->and(hoverCursor($page, 'footer a[href$="/usage"]'))->toBe('pointer');

    $workbench = visit(route('subjects.show', $subject, false))->resize($width, $height);
    $workbench->fill('#url', '284882215');

    expect(hoverCursor($workbench, '[data-testid="back-home"]'))->toBe('pointer')
        ->and(hoverCursor($workbench, '[data-testid="theme-toggle"]'))->toBe('pointer')
        ->and(hoverCursor($workbench, '[data-testid="lens-search"] button[type="submit"]'))->toBe('pointer')
        ->and(hoverCursor($workbench, 'button:has(svg.lucide-history)'))->toBe('pointer')
        ->and(hoverCursor($workbench, 'main header form button[type="submit"]'))->toBe('pointer');
})->with(array_keys(VIEWPORTS));

it('keeps the default cursor on a disabled button', function () {
    $page = visit('/');
    $page->script('() => document.querySelector(\'button[type="submit"]\').setAttribute("disabled", "")');

    expect($page->script('() => getComputedStyle(document.querySelector(\'button[type="submit"]\')).cursor'))->not->toBe('pointer');
});

it('centres everything in the footer', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $page = visit('/')->resize($width, $height);

    $centres = $page->script(<<<'JS'
        () => {
            const footer = document.querySelector('footer').getBoundingClientRect();
            const mid = (r) => (r.left + r.right) / 2;
            const items = ['footer a[href$="/usage"]', '[data-testid="site-note"]'];
            return items.map((s) => Math.abs(mid(document.querySelector(s).getBoundingClientRect()) - mid(footer)));
        }
        JS);
    $align = $page->script('() => getComputedStyle(document.querySelector(\'[data-testid="site-note"]\')).textAlign');

    expect(max($centres))->toBeLessThanOrEqual(1)
        ->and($align)->toBe('center');
})->with(array_keys(VIEWPORTS));

it('shows an empty History', function () {
    visit('/')
        ->click('History')
        ->waitForText('No saved apps yet')
        ->assertNoJavaScriptErrors();
});

it('opens History from an error page', function () {
    Subject::factory()->create(['name' => 'Saved elsewhere']);

    $page = visit('/no-such-page');

    $page->assertSee('Page not found')
        ->click('History')
        ->waitForText('Saved elsewhere')
        ->assertNoJavaScriptErrors();
});

it('centres the brand above the start-view input, fades it out on docking and back again', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    $this->withoutMiddleware(BlockBots::class);

    $page = visit('/')->resize($width, $height);

    $geometry = $page->script(<<<'JS'
        async () => {
            const bar = document.querySelector('[data-testid="lens-bar"]');
            await Promise.all(bar.getAnimations().map((a) => a.finished));
            const brand = document.querySelector('[data-testid="brand"]').getBoundingClientRect();
            const input = document.querySelector('#url').getBoundingClientRect();
            const go = document.querySelector('button[type="submit"]').getBoundingClientRect();
            return { brandMid: (brand.left + brand.right) / 2, rowMid: (input.left + go.right) / 2, brandBottom: brand.bottom, inputTop: input.top, inputMid: (input.top + input.bottom) / 2 };
        }
        JS);

    expect(abs($geometry['brandMid'] - $geometry['rowMid']))->toBeLessThanOrEqual(1)
        ->and($geometry['brandBottom'])->toBeLessThanOrEqual($geometry['inputTop'])
        ->and(abs($geometry['inputMid'] - $height / 2))->toBeLessThanOrEqual($height * 0.1);
    $page->assertVisible('[data-testid="brand"]');
    $page->screenshot(filename: "start-brand-{$viewport}");

    $page->fill('#url', 'https://apps.apple.com/us/app/facebook/id284882215')
        ->press('Go')
        ->waitForText('Pulling reviews');

    $hidden = $page->script('async () => { const el = document.querySelector(\'[data-testid="brand"]\'); await Promise.all(el.getAnimations().map((a) => a.finished)); const s = getComputedStyle(el); return { opacity: s.opacity, visibility: s.visibility, duration: s.transitionDuration }; }');
    expect($hidden)->toBe(['opacity' => '0', 'visibility' => 'hidden', 'duration' => '0.3s']);

    $page->click('[data-testid="back-home"]')
        ->waitForText('ReviewLens fetches an app’s most recent reviews')
        ->assertVisible('[data-testid="brand"]');
    assertNoHorizontalOverflow($page);
})->with(array_keys(VIEWPORTS));

it('hides the brand without a fade under reduced motion', function () {
    $page = visit('/', ['reducedMotion' => 'reduce']);

    expect($page->script('() => getComputedStyle(document.querySelector(\'[data-testid="brand"]\')).transitionDuration'))->toBe('0s');
});
