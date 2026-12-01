<?php

use App\Enums\IngestionStatus;
use App\Enums\ThemesStatus;
use App\Http\Middleware\BlockBots;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Progress on the workbench (replaces the separate ingestion progress page): looking up
 * the app, pulling reviews, generating the review summary.
 */

beforeEach(fn () => $this->withoutMiddleware(BlockBots::class));

it('docks the bar on submit and shows progress under it on the workbench', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);

    $page = visit('/')->resize($width, $height);

    $page->fill('#url', 'https://apps.apple.com/us/app/facebook/id284882215')
        ->press('Go')
        ->waitForText('Pulling reviews')
        ->assertAttribute('[data-testid="lens-bar"]', 'data-docked', 'true')
        ->assertSeeIn('[data-testid="analysis-progress"]', 'Pulling reviews')
        ->assertSee('Facebook')
        ->assertNoJavaScriptErrors();

    $subject = Subject::sole();
    expect($page->script('() => window.location.pathname'))->toBe(route('subjects.show', $subject, false))
        ->and($page->script('async () => { const bar = document.querySelector(\'[data-testid="lens-bar"]\'); await Promise.all(bar.getAnimations().map((a) => a.finished)); return document.querySelector("#url").getBoundingClientRect().top; }'))->toBeLessThan(120)
        ->and(Ingestion::sole()->status)->toBe(IngestionStatus::Queued);

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "workbench-submitted-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('starts at once when a full link with a storefront is pasted', function () {
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-gb'))]);

    $page = visit('/');

    $page->script(<<<'JS'
        () => {
            const input = document.querySelector('#url');
            const data = new DataTransfer();
            data.setData('text/plain', 'https://apps.apple.com/gb/app/facebook/id284882215');
            input.focus();
            input.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
        }
        JS);

    $page->waitForText('Pulling reviews')
        ->assertValue('#url', 'https://apps.apple.com/gb/app/facebook/id284882215');

    expect(Subject::sole()->locale)->toBe('gb');
});

it('waits for Go when a bare app ID is pasted', function () {
    Http::fake();

    $page = visit('/');

    $page->script(<<<'JS'
        () => {
            const input = document.querySelector('#url');
            const data = new DataTransfer();
            data.setData('text/plain', '284882215');
            input.focus();
            input.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
        }
        JS);

    // The browser's default paste doesn't run for a synthetic event, so type it in.
    $page->fill('#url', '284882215')
        ->assertVisible('#country')
        ->assertAttribute('[data-testid="lens-bar"]', 'data-docked', 'false');

    Http::assertNothingSent();
    expect(Subject::count())->toBe(0);
});

it('shows a determinate bar while reviews are pulled', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    $subject = Subject::factory()->create([
        'name' => 'An Extraordinarily Long App Name That Keeps Going '.str_repeat('Unbreakable', 8),
    ]);
    Ingestion::factory()->for($subject)->running()->create(['pages_fetched' => 3, 'reviews_seen' => 150]);

    $page = visit(route('subjects.show', $subject, false))->resize($width, $height)->refresh();

    $page->assertNoSmoke()
        ->assertAttribute('[data-testid="lens-bar"]', 'data-docked', 'true')
        ->assertAttribute('[data-testid="stage-reviews"]', 'data-state', 'active')
        ->assertAttribute('[data-testid="stage-reviews"] [role="progressbar"]', 'aria-valuenow', '30')
        ->assertSeeIn('[data-testid="analysis-progress"]', '150 reviews so far')
        ->assertDontSee('Generating the review summary')
        ->assertDontSee('Refresh reviews');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "workbench-pulling-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('shows theme progress under the Themes heading, with the page usable, once the reviews are in', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->succeeded(20)->create(['themes_status' => ThemesStatus::Running]);
    Review::factory()->count(20)->for($subject)->create();

    $page = visit(route('subjects.show', $subject, false))->resize($width, $height)->refresh();

    // No overlay card and no blur: coverage, charts and chat are usable.
    $page->assertNoSmoke()
        ->assertMissing('[data-testid="analysis-progress"]')
        ->assertMissing('[data-testid="progress-dock"]')
        ->assertVisible('[data-testid="themes-progress"]')
        ->assertSeeIn('[data-testid="themes-progress"]', 'Generating themes…')
        ->assertAttribute('[data-testid="themes-progress"]', 'aria-live', 'polite')
        ->assertVisible('[data-testid="themes-progress"] [role="progressbar"]');

    $layout = $page->script(<<<'JS'
        () => {
            const heading = document.querySelector('#themes-heading').getBoundingClientRect();
            const progress = document.querySelector('[data-testid="themes-progress"]').getBoundingClientRect();
            const skeleton = document.querySelector('[data-testid="theme-skeleton"]').getBoundingClientRect();
            return {
                gap: progress.top - heading.bottom,
                skeletonsBelow: skeleton.top >= progress.bottom,
                skeletons: document.querySelectorAll('[data-testid="theme-skeleton"]').length,
                blur: getComputedStyle(document.querySelector('main')).filter,
            };
        }
        JS);

    expect($layout['gap'])->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(16)
        ->and($layout['skeletonsBelow'])->toBeTrue()
        ->and($layout['skeletons'])->toBe(6)
        ->and($layout['blur'])->toBe('none');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "workbench-summarising-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('shows no indicator once everything is done', function () {
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->succeeded(20)->create(['themes_status' => ThemesStatus::Succeeded]);
    Review::factory()->count(20)->for($subject)->create();

    visit(route('subjects.show', $subject, false))
        ->assertNoSmoke()
        ->assertMissing('[data-testid="analysis-progress"]')
        ->assertSee('Refresh reviews');
});

it('picks up progress by polling: overlay while pulling, then theme progress under Themes, then the themes', function () {
    $subject = Subject::factory()->create();
    $ingestion = Ingestion::factory()->for($subject)->running()->create(['pages_fetched' => 1, 'reviews_seen' => 50]);
    $review = Review::factory()->count(20)->for($subject)->create()->first();

    $page = visit(route('subjects.show', $subject, false));
    $page->assertSee('Pulling reviews');

    $ingestion->update(['status' => IngestionStatus::Succeeded, 'pages_fetched' => 2, 'reviews_seen' => 20, 'finished_at' => now(), 'themes_status' => ThemesStatus::Running]);
    $page->waitForText('Generating themes…')
        ->assertMissing('[data-testid="analysis-progress"]')
        ->assertVisible('[data-testid="themes-progress"]');
    $blur = $page->script('async () => { const main = document.querySelector("main"); await Promise.all(main.getAnimations().map((a) => a.finished)); return getComputedStyle(main).filter; }');
    expect($blur)->toBe('none');

    Theme::factory()->for($subject)->create(['label' => 'Freshly extracted', 'review_ids' => [$review->id], 'review_count' => 1]);
    $ingestion->update(['themes_status' => ThemesStatus::Succeeded]);

    $page->waitForText('Freshly extracted')
        ->assertMissing('[data-testid="themes-progress"]')
        ->assertMissing('[data-testid="theme-skeleton"]')
        ->assertSee('Refresh reviews');
});

it('shows a failed ingestion with its error and the refresh button', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->failed(
        'The App Store returned HTTP 503 for page 7 of the review feed. Try again later. '
        .str_repeat('Averyveryverylongtokenwithoutanyspaces', 4),
    )->create();

    $page = visit(route('subjects.show', $subject, false))->resize($width, $height)->refresh();

    $page->assertNoSmoke()
        ->assertSeeIn('[data-testid="analysis-progress"] [role="alert"]', 'HTTP 503 for page 7')
        ->assertSee('Refresh reviews');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "workbench-failed-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('lands old progress links on the workbench', function () {
    $ingestion = Ingestion::factory()->running()->create();

    $page = visit(route('ingestions.show', $ingestion, false));

    $page->assertNoSmoke()->assertSee('Pulling reviews');
    expect($page->script('() => window.location.pathname'))->toBe(route('subjects.show', $ingestion->subject_id, false));
});

it('hides History and disables Go after a submit until the input changes', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);
    $url = 'https://apps.apple.com/us/app/facebook/id284882215';

    $page = visit('/')->resize($width, $height);

    $page->fill('#url', $url)
        ->press('Go')
        ->waitForText('Pulling reviews')
        ->assertMissing('button:has(svg.lucide-history)')
        ->assertButtonDisabled('Go');

    $page->fill('#url', $url.'?see-all=reviews')
        ->assertButtonEnabled('Go')
        ->assertVisible('button:has(svg.lucide-history)')
        ->fill('#url', $url)
        ->assertButtonDisabled('Go');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "workbench-locked-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('keeps Go enabled after a rejected submit, so it can be retried', function () {
    Http::fake(['itunes.apple.com/lookup*' => appleResponse('oops', 503)]);

    $page = visit('/');

    $page->fill('#url', 'https://apps.apple.com/us/app/facebook/id284882215')
        ->press('Go')
        ->waitForText('The App Store returned HTTP 503')
        ->assertButtonEnabled('Go')
        ->assertVisible('button:has(svg.lucide-history)');
});

it('puts a back arrow beside the docked bar that returns to the cleared start view', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    Queue::fake();
    Http::fake(['itunes.apple.com/lookup*' => appleResponse(appStoreFixture('lookup-us'))]);

    $page = visit('/')->resize($width, $height);
    $page->assertMissing('[data-testid="back-home"]');

    $page->fill('#url', 'https://apps.apple.com/us/app/facebook/id284882215')
        ->press('Go')
        ->waitForText('Pulling reviews')
        ->assertVisible('[data-testid="back-home"]');

    $geometry = $page->script(<<<'JS'
        async () => {
            const bar = document.querySelector('[data-testid="lens-bar"]');
            await Promise.all(bar.getAnimations().map((a) => a.finished));
            const arrow = document.querySelector('[data-testid="back-home"]').getBoundingClientRect();
            const input = document.querySelector('#url').getBoundingClientRect();
            const main = document.querySelector('main');
            const contentLeft = main.getBoundingClientRect().left + parseFloat(getComputedStyle(main).paddingLeft);
            return {
                arrowMid: (arrow.top + arrow.bottom) / 2,
                inputMid: (input.top + input.bottom) / 2,
                arrowLeft: arrow.left,
                contentLeft,
                arrowRight: arrow.right,
                inputLeft: input.left,
            };
        }
        JS);

    expect(abs($geometry['arrowMid'] - $geometry['inputMid']))->toBeLessThanOrEqual(1)
        ->and(abs($geometry['arrowLeft'] - $geometry['contentLeft']))->toBeLessThanOrEqual(1)
        ->and($geometry['arrowRight'])->toBeLessThanOrEqual($geometry['inputLeft']);

    $page->screenshot(filename: "workbench-back-arrow-{$viewport}");

    $page->click('[data-testid="back-home"]')
        ->waitForText('ReviewLens fetches an app’s most recent reviews')
        ->assertAttribute('[data-testid="lens-bar"]', 'data-docked', 'false')
        ->assertValue('#url', '')
        ->assertMissing('[data-testid="back-home"]')
        ->assertVisible('button:has(svg.lucide-history)');

    assertNoHorizontalOverflow($page);
})->with(array_keys(VIEWPORTS));

it('clears the input when going back to the start view by any route', function () {
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->succeeded(3)->create(['themes_status' => ThemesStatus::Succeeded]);

    // With the back arrow.
    $page = visit(route('subjects.show', $subject, false));
    $page->fill('#url', '284882215')
        ->click('[data-testid="back-home"]')
        ->waitForText('ReviewLens fetches an app’s most recent reviews')
        ->assertValue('#url', '');

    // With the browser's back button.
    $page->fill('#url', '284882215')
        ->click('footer a[href$="/usage"]')
        ->waitForText('Every Claude request is logged')
        ->fill('#url', 'id284882215');
    $page->script('() => history.back()');
    $page->waitForText('ReviewLens fetches an app’s most recent reviews')
        ->assertValue('#url', '');

    // From an error page's "Back to ReviewLens".
    $error = visit('/no-such-page');
    $error->fill('#url', '284882215')
        ->click('Back to ReviewLens')
        ->waitForText('ReviewLens fetches an app’s most recent reviews')
        ->assertValue('#url', '');
});

it('overlays the progress card just below the docked bar, centred, blurring the page behind it', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    $subject = Subject::factory()->create();
    $ingestion = Ingestion::factory()->for($subject)->running()->create(['pages_fetched' => 3, 'reviews_seen' => 150]);
    $done = Subject::factory()->create();
    Ingestion::factory()->for($done)->succeeded(20)->create(['themes_status' => ThemesStatus::Succeeded]);
    Review::factory()->count(20)->for($done)->create();

    $headingTop = '() => document.querySelector("main h1").getBoundingClientRect().top';
    $withoutCard = visit(route('subjects.show', $done, false))->resize($width, $height)->refresh()->script($headingTop);

    $page = visit(route('subjects.show', $subject, false))->resize($width, $height)->refresh();
    $page->assertVisible('[data-testid="analysis-progress"]')
        ->assertAttribute('[data-testid="analysis-progress"]', 'role', 'status')
        ->assertAttribute('[data-testid="analysis-progress"]', 'aria-live', 'polite');

    $geometry = $page->script(<<<'JS'
        () => {
            const card = document.querySelector('[data-testid="analysis-progress"]').getBoundingClientRect();
            const form = document.querySelector('[data-testid="lens-search"]').getBoundingClientRect();
            const blur = (el) => getComputedStyle(el).filter;
            return {
                position: getComputedStyle(document.querySelector('[data-testid="progress-dock"]')).position,
                cx: (card.left + card.right) / 2,
                formCx: (form.left + form.right) / 2,
                gap: card.top - form.bottom,
                left: card.left,
                right: card.right,
                main: blur(document.querySelector('main')),
                footer: blur(document.querySelector('footer')),
                bar: blur(document.querySelector('[data-testid="lens-bar"]')),
                toggle: blur(document.querySelector('[data-testid="theme-toggle"]')),
            };
        }
        JS);

    expect($geometry['position'])->toBe('absolute')
        ->and($geometry['gap'])->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(16)
        ->and($geometry['left'])->toBeGreaterThanOrEqual(16)
        ->and($geometry['right'])->toBeLessThanOrEqual($width - 16)
        ->and($geometry['main'])->toContain('blur(')
        ->and($geometry['footer'])->toContain('blur(')
        ->and($geometry['bar'])->toBe('none')
        ->and($geometry['toggle'])->toBe('none')
        ->and($page->script($headingTop))->toBe($withoutCard);

    // Centred on the page from md up (the bar sits between the back arrow and the
    // toggle), and on the bar on mobile.
    $centre = $viewport === 'desktop' ? $width / 2 : $geometry['formCx'];
    expect(abs($geometry['cx'] - $centre))->toBeLessThanOrEqual(24);

    // The bar stays usable above the card.
    $page->fill('#url', '284882215')->assertVisible('#country');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "progress-overlay-{$viewport}");

    // Once the reviews are in, the card goes and the blur clears, even though themes
    // are still generating (that progress shows under the Themes heading).
    Review::factory()->count(20)->for($subject)->create();
    $ingestion->update(['status' => IngestionStatus::Succeeded, 'finished_at' => now(), 'themes_status' => ThemesStatus::Running]);

    $page->waitForText('Generating themes…')
        ->assertMissing('[data-testid="analysis-progress"]');
    $cleared = $page->script('async () => { const main = document.querySelector("main"); await Promise.all(main.getAnimations().map((a) => a.finished)); return [getComputedStyle(main).filter, getComputedStyle(document.querySelector("footer")).filter]; }');
    expect($cleared)->toBe(['none', 'none']);
})->with(array_keys(VIEWPORTS));

it('clears the blur when the ingestion fails and shows the error in the page flow', function () {
    $subject = Subject::factory()->create();
    $ingestion = Ingestion::factory()->for($subject)->running()->create();

    $page = visit(route('subjects.show', $subject, false));
    expect($page->script('() => getComputedStyle(document.querySelector("main")).filter'))->toContain('blur(');

    $ingestion->update(['status' => IngestionStatus::Failed, 'error' => 'Apple is down.', 'finished_at' => now()]);

    $page->waitForText('Pulling reviews failed: Apple is down.')
        ->assertMissing('[data-testid="progress-dock"]')
        ->assertSee('Refresh reviews');

    $state = $page->script('async () => { const main = document.querySelector("main"); await Promise.all(main.getAnimations().map((a) => a.finished)); const card = document.querySelector(\'[data-testid="analysis-progress"]\').getBoundingClientRect(); return { filter: getComputedStyle(main).filter, cardAboveMain: card.bottom <= main.getBoundingClientRect().top }; }');
    expect($state)->toBe(['filter' => 'none', 'cardAboveMain' => true]);
});

it('blurs without a transition under reduced motion', function () {
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->running()->create();

    $page = visit(route('subjects.show', $subject, false), ['reducedMotion' => 'reduce']);

    expect($page->script('() => getComputedStyle(document.querySelector("main")).transitionDuration'))->toBe('0s')
        ->and($page->script('() => getComputedStyle(document.querySelector("main")).filter'))->toContain('blur(');
});

it('opens an already-saved app from the bar without re-ingesting', function () {
    Http::fake();
    Queue::fake();
    $subject = Subject::factory()->create(['external_id' => '284882215', 'locale' => 'us', 'name' => 'Saved Facebook']);
    Ingestion::factory()->for($subject)->succeeded(3)->create(['themes_status' => ThemesStatus::Succeeded]);

    $page = visit('/');
    $page->fill('#url', '284882215')
        ->press('Go')
        ->waitForText('Saved Facebook')
        ->assertMissing('[data-testid="analysis-progress"]')
        ->assertAttribute('[data-testid="lens-bar"]', 'data-docked', 'true');

    expect($page->script('() => window.location.pathname'))->toBe(route('subjects.show', $subject, false))
        ->and(Ingestion::count())->toBe(1);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
});
