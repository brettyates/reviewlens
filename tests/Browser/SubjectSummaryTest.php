<?php

use App\Enums\ThemeKind;
use App\Enums\ThemesStatus;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;

/**
 * Loads the page at the viewport's size. Charts measure their container on load, so the page
 * reloads after the resize rather than racing Recharts' resize observer.
 */
function visitSubject(Subject $subject, string $viewport): mixed
{
    [$width, $height] = VIEWPORTS[$viewport];

    return visit(route('subjects.show', $subject, false))->resize($width, $height)->refresh();
}

/**
 * A subject with 30 reviews over ~2 months (a weekly trend), one long-labelled theme of each kind.
 */
function seedSummarySubject(): Subject
{
    $subject = Subject::factory()->create([
        'name' => 'An Extraordinarily Long App Name That Keeps Going '.str_repeat('Unbreakable', 8),
        'rating_count' => 1_234_567,
    ]);
    Ingestion::factory()->for($subject)->succeeded(30)->create(['themes_status' => ThemesStatus::Succeeded]);

    $reviews = collect(range(0, 29))->map(fn (int $i) => Review::factory()->for($subject)->create([
        'rating' => $i % 5 + 1,
        'title' => "Review title {$i}",
        'body' => "Review body {$i} ".str_repeat('Averyveryverylongtokenwithoutanyspaces', 3),
        'published_at' => now()->subDays($i * 2),
    ]));

    Theme::factory()->for($subject)->create([
        'kind' => ThemeKind::Praise,
        'label' => 'Lovely widgets and a remarkably configurable home screen',
        'summary' => 'Reviewers like the widgets. '.str_repeat('Unbreakablesummarytoken', 4),
        'review_ids' => $reviews->take(12)->pluck('id')->all(),
        'review_count' => 12,
        'position' => 0,
    ]);
    Theme::factory()->for($subject)->create([
        'kind' => ThemeKind::PainPoint,
        'label' => 'Crashes after the latest update',
        'summary' => 'The app crashes on launch since the update.',
        'review_ids' => $reviews->slice(12, 3)->pluck('id')->values()->all(),
        'review_count' => 3,
        'position' => 1,
    ]);

    return $subject;
}

it('shows the summary with charts, themes and the readiness badge', function (string $viewport) {
    $subject = seedSummarySubject();

    $page = visitSubject($subject, $viewport);

    $page->assertNoSmoke()
        ->assertVisible('[data-testid="readiness-badge"]')
        ->assertSee('Ready for analysis')
        ->assertSee('Coverage')
        ->assertSee('1,234,567 ratings in total')
        ->assertVisible('[data-testid="distribution-chart"]')
        ->assertVisible('[data-testid="trend-chart"]')
        ->assertSee('Average rating by week')
        ->assertCount('[data-testid="distribution-chart"] .recharts-bar-rectangle', 5)
        ->assertCount('[data-testid="theme"]', 2);

    $trendPath = $page->script('() => document.querySelector(\'[data-testid="trend-chart"] path.recharts-line-curve\')?.getAttribute("d") ?? ""');
    expect($trendPath)->toStartWith('M');

    // The charts stay inside their cards.
    $chartsFit = $page->script('() => [...document.querySelectorAll(\'[data-slot="chart"]\')].every((chart) => chart.scrollWidth <= chart.clientWidth + 1 && chart.getBoundingClientRect().right <= document.documentElement.clientWidth)');
    expect($chartsFit)->toBeTrue();

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "summary-{$viewport}");

    // Tap a theme: its reviews expand inline, paged.
    $page->click('Lovely widgets and a remarkably configurable home screen')
        ->assertVisible('[data-testid="theme-reviews"]')
        ->assertCount('[data-testid="theme-reviews"] li', 10)
        ->assertSee('Show more (2 left)');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "summary-theme-open-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('switches between the Summary and Chat tabs on mobile', function () {
    $subject = seedSummarySubject();

    $page = visitSubject($subject, 'mobile');

    $page->assertVisible('[role="tablist"]')
        ->assertVisible('[data-testid="summary"]')
        ->assertMissing('[data-testid="chat-placeholder"]');

    $page->click('[role="tab"]:has-text("Chat")')
        ->assertVisible('[data-testid="chat-placeholder"]')
        ->assertSee('Questions arrive in the next phase')
        ->assertMissing('[data-testid="summary"]');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: 'summary-chat-tab-mobile');

    $page->click('[role="tab"]:has-text("Summary")')
        ->assertVisible('[data-testid="summary"]')
        ->assertVisible('[data-testid="distribution-chart"]')
        ->assertMissing('[data-testid="chat-placeholder"]');

    // The charts render again after their tab was hidden.
    $page->assertCount('[data-testid="distribution-chart"] .recharts-bar-rectangle', 5);
    assertNoHorizontalOverflow($page);
});

it('shows summary and chat side by side on desktop, without tabs', function () {
    $subject = seedSummarySubject();

    $page = visitSubject($subject, 'desktop');

    $page->assertMissing('[role="tablist"]')
        ->assertVisible('[data-testid="summary"]')
        ->assertVisible('[data-testid="chat-placeholder"]');

    assertNoHorizontalOverflow($page);
});

it('warns when the data is not ready yet', function (string $viewport) {
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->succeeded(5)->create([
        'themes_status' => ThemesStatus::Failed,
        'themes_error' => 'The Claude request failed: HTTP 529: OverloadedException Overloaded',
    ]);
    Review::factory()->count(5)->for($subject)->create(['published_at' => now()->subDays(400)]);
    Review::factory()->for($subject)->create(['published_at' => now()]);

    $page = visitSubject($subject, $viewport);

    $page->assertNoSmoke()
        ->assertVisible('[data-testid="readiness-badge"]')
        ->assertSee('Only 6 reviews')
        ->assertDontSee('Ready for analysis')
        ->assertSee('Theme extraction failed')
        ->assertSee('Average rating by month');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "summary-not-ready-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('picks up extracted themes by polling', function () {
    $subject = Subject::factory()->create();
    $ingestion = Ingestion::factory()->for($subject)->succeeded(20)->create(['themes_status' => ThemesStatus::Running]);
    $review = Review::factory()->count(20)->for($subject)->create()->first();

    $page = visit(route('subjects.show', $subject, false));
    $page->assertSee('Extracting themes');

    Theme::factory()->for($subject)->create(['label' => 'Freshly extracted', 'review_ids' => [$review->id], 'review_count' => 1]);
    $ingestion->update(['themes_status' => ThemesStatus::Succeeded]);

    $page->waitForText('Freshly extracted')
        ->assertSee('Ready for analysis');
});
