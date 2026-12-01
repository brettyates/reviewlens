<?php

use App\Enums\ThemeKind;
use App\Enums\ThemesStatus;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;
use App\Summary\SubjectSummary;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function seedReviews(Subject $subject, array $rows): array
{
    return array_map(fn (array $row) => Review::factory()->for($subject)->create([
        'rating' => $row[0],
        'published_at' => $row[1],
    ]), $rows);
}

it('returns correct aggregates for a seeded data set', function () {
    $subject = Subject::factory()->create(['rating_count' => 12_345, 'locale' => 'gb']);
    Ingestion::factory()->for($subject)->succeeded(5)->create([
        'pages_fetched' => 2, 'reviews_duplicate' => 0, 'themes_status' => ThemesStatus::Succeeded,
    ]);
    // A later refresh: the coverage counters come from it.
    Ingestion::factory()->for($subject)->succeeded(0)->create([
        'pages_fetched' => 3, 'reviews_seen' => 6, 'reviews_new' => 1, 'reviews_duplicate' => 5, 'themes_status' => ThemesStatus::Succeeded,
    ]);
    $reviews = seedReviews($subject, [
        [5, '2026-11-01 10:00:00+00'],
        [5, '2026-11-01 22:00:00+00'],
        [4, '2026-11-02 09:00:00+00'],
        [1, '2026-11-02 12:00:00+00'],
        [2, '2026-11-05 08:00:00+00'],
        [5, '2026-11-05 23:59:00+00'],
    ]);
    Review::factory()->for(Subject::factory())->count(3)->create(['rating' => 3]);
    Theme::factory()->for($subject)->create([
        'kind' => ThemeKind::PainPoint, 'label' => 'Crashes', 'summary' => 'It crashes.',
        'review_ids' => [$reviews[3]->id, $reviews[4]->id], 'review_count' => 2, 'position' => 0,
    ]);

    $summary = app(SubjectSummary::class)->for($subject);

    expect($summary['coverage'])->toBe([
        'review_count' => 6,
        'first_review_at' => '2026-11-01T10:00:00+00:00',
        'last_review_at' => '2026-11-05T23:59:00+00:00',
        'rating_count' => 12_345,
        'reviews_duplicate' => 5,
        'pages_fetched' => 3,
        'ingested_at' => $subject->ingestions()->latest('id')->first()->finished_at->toIso8601String(),
    ]);

    // Zero-filled 1–5; another subject's 3-star reviews are excluded.
    expect($summary['distribution'])->toBe([
        ['rating' => 1, 'count' => 1],
        ['rating' => 2, 'count' => 1],
        ['rating' => 3, 'count' => 0],
        ['rating' => 4, 'count' => 1],
        ['rating' => 5, 'count' => 3],
    ]);

    // A 4-day span buckets by day (UTC).
    expect($summary['trend'])->toBe([
        'bucket' => 'day',
        'points' => [
            ['period' => '2026-11-01', 'average' => 5.0, 'count' => 2],
            ['period' => '2026-11-02', 'average' => 2.5, 'count' => 2],
            ['period' => '2026-11-05', 'average' => 3.5, 'count' => 2],
        ],
    ]);

    expect($summary['themes'])->toHaveCount(1)
        ->and($summary['themes'][0])->toMatchArray(['kind' => 'pain_point', 'label' => 'Crashes', 'review_count' => 2])
        ->and(array_keys($summary['reviews']))->toEqualCanonicalizing([$reviews[3]->id, $reviews[4]->id])
        ->and($summary['reviews'][$reviews[3]->id]['rating'])->toBe(1)
        ->and($summary['reviews'][$reviews[3]->id])->not->toHaveKey('author')
        ->and($summary['themes_status'])->toBe('succeeded')
        ->and($summary['readiness'])->toBe(['ready' => false, 'reason' => 'too_few_reviews', 'message' => 'Only 6 reviews: at least 20 are needed for a reliable analysis.']);
});

it('buckets the trend by day, week or month depending on the span', function (string $first, string $last, string $bucket) {
    expect(SubjectSummary::bucketFor(CarbonImmutable::parse($first), CarbonImmutable::parse($last)))->toBe($bucket);
})->with([
    'same day' => ['2026-11-28', '2026-11-28', 'day'],
    '31 days' => ['2026-10-01', '2026-11-01', 'day'],
    '32 days' => ['2026-10-01', '2026-11-02', 'week'],
    '26 weeks' => ['2026-01-01', '2026-07-02', 'week'],
    '26 weeks and a day' => ['2026-01-01', '2026-07-03', 'month'],
    'two years' => ['2024-11-01', '2026-11-01', 'month'],
]);

it('averages by ISO week and by month in the database', function () {
    $weekly = Subject::factory()->create();
    seedReviews($weekly, [
        [5, '2026-09-01 10:00:00+00'], // Tuesday: week of Mon 2026-08-31
        [3, '2026-09-06 10:00:00+00'], // Sunday: same week
        [1, '2026-11-01 10:00:00+00'],
    ]);
    $monthly = Subject::factory()->create();
    seedReviews($monthly, [
        [4, '2025-01-15 10:00:00+00'],
        [2, '2025-01-31 23:00:00+00'],
        [5, '2026-11-01 10:00:00+00'],
    ]);

    expect(app(SubjectSummary::class)->for($weekly)['trend'])->toBe(['bucket' => 'week', 'points' => [
        ['period' => '2026-08-31', 'average' => 4.0, 'count' => 2],
        ['period' => '2026-10-26', 'average' => 1.0, 'count' => 1],
    ]])->and(app(SubjectSummary::class)->for($monthly)['trend'])->toBe(['bucket' => 'month', 'points' => [
        ['period' => '2025-01-01', 'average' => 3.0, 'count' => 2],
        ['period' => '2026-11-01', 'average' => 5.0, 'count' => 1],
    ]]);
});

it('handles a subject with no reviews yet', function () {
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->running()->create();

    $summary = app(SubjectSummary::class)->for($subject);

    expect($summary['coverage']['review_count'])->toBe(0)
        ->and($summary['coverage']['first_review_at'])->toBeNull()
        ->and($summary['coverage']['pages_fetched'])->toBeNull()
        ->and($summary['trend'])->toBe(['bucket' => 'day', 'points' => []])
        ->and(array_column($summary['distribution'], 'count'))->toBe([0, 0, 0, 0, 0])
        ->and($summary['readiness']['reason'])->toBe('ingestion_running');
});

it('is ready with 20 reviews and themes done', function () {
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->succeeded(20)->create(['themes_status' => ThemesStatus::Succeeded]);
    Review::factory()->count(20)->for($subject)->create();

    expect(app(SubjectSummary::class)->for($subject)['readiness'])
        ->toBe(['ready' => true, 'reason' => null, 'message' => 'Ready for analysis']);
});

it('renders the subject page with the summary prop', function () {
    $subject = Subject::factory()->create(['name' => 'Fixture App']);
    $ingestion = Ingestion::factory()->for($subject)->succeeded(3)->create(['themes_status' => ThemesStatus::Pending]);
    Review::factory()->count(3)->for($subject)->create(['rating' => 4, 'published_at' => '2026-11-28 12:00:00+00']);

    $this->get(route('subjects.show', $subject))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('subjects/show')
            ->missing('auth')
            ->where('subject.id', $subject->id)
            ->where('subject.name', 'Fixture App')
            ->where('subject.store_url', "https://apps.apple.com/{$subject->locale}/app/id{$subject->external_id}")
            ->where('subject.review_count', 3)
            ->where('ingestion.id', $ingestion->id)
            ->where('ingestion.themes_status', 'pending')
            ->where('summary.coverage.review_count', 3)
            ->where('summary.distribution.3', ['rating' => 4, 'count' => 3])
            ->where('summary.themes_status', 'pending')
            ->where('summary.readiness.reason', 'too_few_reviews')
            ->has('summary.trend.points', 1));
});

it('serves a partial reload of only the summary, for polling', function () {
    $subject = Subject::factory()->create();
    Ingestion::factory()->for($subject)->succeeded()->create(['themes_status' => ThemesStatus::Running]);

    $this->get(route('subjects.show', $subject))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('summary', fn (Assert $reload) => $reload
            ->where('summary.themes_status', 'running')
            ->missing('subject')
            ->missing('ingestion')));
});

it('returns 404 for an unknown subject', function () {
    $this->get('/subjects/999999')->assertNotFound();
});
