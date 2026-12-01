<?php

use App\Ai\ThemeExtractor;
use App\Enums\AiPurpose;
use App\Enums\ThemeKind;
use App\Enums\ThemesStatus;
use App\Jobs\ExtractThemes;
use App\Jobs\IngestReviews;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->subject = Subject::factory()->create(['name' => 'Fixture App']);
    $this->ingestion = Ingestion::factory()->for($this->subject)->succeeded(4)->create(['themes_status' => ThemesStatus::Pending]);
    $this->reviews = Review::factory()->count(4)->for($this->subject)->sequence(
        ['body' => 'BODY-A crashes after the update'],
        ['body' => 'BODY-B crashes constantly'],
        ['body' => 'BODY-C lovely widgets'],
        ['body' => 'BODY-D widgets are great'],
    )->create();
    $this->foreign = Review::factory()->create(['body' => 'BODY-FOREIGN another app']);
});

function themesResponse(array ...$themes): array
{
    return ['themes' => $themes];
}

it('stores themes, keeping only this subject’s review IDs', function () {
    [$a, $b, $c, $d] = $this->reviews->pluck('id')->all();

    $this->ai->respondWith(themesResponse(
        ['kind' => 'pain_point', 'label' => 'Crashes after update', 'summary' => 'The app crashes.', 'review_ids' => [$a, $b, $b, $this->foreign->id, 999_999]],
        ['kind' => 'praise', 'label' => 'Widgets', 'summary' => 'People like the widgets.', 'review_ids' => [$c, $d]],
        ['kind' => 'praise', 'label' => 'Only foreign IDs', 'summary' => 'Dropped.', 'review_ids' => [$this->foreign->id]],
        ['kind' => 'mystery', 'label' => 'Bad kind', 'summary' => 'Dropped.', 'review_ids' => [$a]],
    ));

    $status = app(ThemeExtractor::class)->extract($this->ingestion);

    expect($status)->toBe(ThemesStatus::Succeeded)
        ->and($this->ingestion->fresh()->themes_status)->toBe(ThemesStatus::Succeeded)
        ->and($this->ingestion->fresh()->themes_error)->toBeNull();

    $themes = $this->subject->themes()->get();
    expect($themes)->toHaveCount(2)
        ->and($themes[0]->kind)->toBe(ThemeKind::PainPoint)
        ->and($themes[0]->label)->toBe('Crashes after update')
        ->and($themes[0]->review_ids)->toBe([$a, $b])
        ->and($themes[0]->review_count)->toBe(2)
        ->and($themes[0]->position)->toBe(0)
        ->and($themes[0]->ingestion_id)->toBe($this->ingestion->id)
        ->and($themes[1]->label)->toBe('Widgets')
        ->and($themes[1]->review_ids)->toBe([$c, $d])
        ->and($themes[1]->position)->toBe(1);
});

it('sends one Sonnet request with only this subject’s normalized reviews, in the reviews block', function () {
    $this->ai->respondWith(themesResponse(['kind' => 'praise', 'label' => 'Widgets', 'summary' => 'Liked.', 'review_ids' => [$this->reviews[2]->id]]));

    app(ThemeExtractor::class)->extract($this->ingestion);

    expect($this->ai->requests)->toHaveCount(1);
    $request = $this->ai->requests[0];

    expect($request->purpose)->toBe(AiPurpose::Themes)
        ->and($request->model)->toBe(config('ai.models.themes'))
        ->and($request->model)->toBe('claude-sonnet-5-5')
        ->and($request->effort)->toBe('medium')
        ->and($request->cacheReviews)->toBeFalse()
        ->and($request->subjectId)->toBe($this->subject->id)
        ->and($request->ingestionId)->toBe($this->ingestion->id)
        ->and($request->promptVersion)->toMatch('/^themes\.md@[0-9a-f]{12}$/')
        ->and($request->jsonSchema['required'])->toBe(['themes'])
        ->and($request->reviews->count())->toBe(4)
        ->and($request->reviews->reviewIds())->toEqualCanonicalizing($this->reviews->pluck('id')->all())
        ->and($request->reviews->text())->toContain('BODY-A')
        ->and($request->reviews->text())->not->toContain('BODY-FOREIGN');

    // Review text never reaches the instructions or the messages.
    expect($request->systemPrompt)->toContain('Fixture App')
        ->and($request->systemPrompt)->not->toContain('BODY-')
        ->and(json_encode($request->messages))->not->toContain('BODY-');
});

it('keeps the old themes and marks the extraction failed on an API error', function () {
    $old = Theme::factory()->for($this->subject)->create(['label' => 'Old theme', 'review_ids' => [$this->reviews[0]->id], 'review_count' => 1]);
    $this->ai->fail();

    $status = app(ThemeExtractor::class)->extract($this->ingestion);

    expect($status)->toBe(ThemesStatus::Failed)
        ->and($this->ingestion->fresh()->themes_error)->toContain('529')
        ->and($this->subject->themes()->pluck('id')->all())->toBe([$old->id]);
});

it('keeps the old themes and marks the extraction failed on a refusal', function () {
    $old = Theme::factory()->for($this->subject)->create(['label' => 'Old theme']);
    $this->ai->refuse('cyber');

    $status = app(ThemeExtractor::class)->extract($this->ingestion);

    expect($status)->toBe(ThemesStatus::Failed)
        ->and($this->ingestion->fresh()->themes_error)->toBe('Claude declined to extract themes (cyber).')
        ->and($this->subject->themes()->pluck('id')->all())->toBe([$old->id]);
});

it('keeps the old themes when no theme survives the ID check', function () {
    $old = Theme::factory()->for($this->subject)->create(['label' => 'Old theme']);
    $this->ai->respondWith(themesResponse(['kind' => 'praise', 'label' => 'Foreign', 'summary' => 'x', 'review_ids' => [$this->foreign->id]]));

    expect(app(ThemeExtractor::class)->extract($this->ingestion))->toBe(ThemesStatus::Failed)
        ->and($this->subject->themes()->pluck('id')->all())->toBe([$old->id]);
});

it('replaces the old theme set when a new extraction succeeds', function () {
    Theme::factory()->for($this->subject)->create(['label' => 'Old theme']);
    $otherSubjectTheme = Theme::factory()->create(['label' => 'Another subject']);
    $this->ai->respondWith(themesResponse(['kind' => 'praise', 'label' => 'New theme', 'summary' => 'x', 'review_ids' => [$this->reviews[0]->id]]));

    app(ThemeExtractor::class)->extract($this->ingestion);

    expect($this->subject->themes()->pluck('label')->all())->toBe(['New theme'])
        ->and($otherSubjectTheme->fresh())->not->toBeNull();
});

it('caps each kind at six themes', function () {
    $id = $this->reviews[0]->id;
    $praise = array_map(fn (int $i) => ['kind' => 'praise', 'label' => "Praise {$i}", 'summary' => 'x', 'review_ids' => [$id]], range(1, 8));
    $this->ai->respondWith(['themes' => $praise]);

    app(ThemeExtractor::class)->extract($this->ingestion);

    expect($this->subject->themes()->count())->toBe(6);
});

it('skips re-extraction on a refresh with no new or changed reviews', function () {
    Theme::factory()->for($this->subject)->create(['label' => 'Kept']);
    $refresh = Ingestion::factory()->for($this->subject)->succeeded(0)->create([
        'reviews_seen' => 4, 'reviews_new' => 0, 'reviews_duplicate' => 4, 'reviews_updated' => 0, 'themes_status' => ThemesStatus::Pending,
    ]);

    ExtractThemes::dispatchSync($refresh);

    expect($this->ai->requests)->toBe([])
        ->and($refresh->fresh()->themes_status)->toBe(ThemesStatus::Skipped)
        ->and($this->subject->themes()->pluck('label')->all())->toBe(['Kept']);
});

it('re-extracts on a refresh that changed a review', function () {
    Theme::factory()->for($this->subject)->create(['label' => 'Old']);
    $refresh = Ingestion::factory()->for($this->subject)->succeeded(0)->create(['reviews_updated' => 1, 'themes_status' => ThemesStatus::Pending]);
    $this->ai->respondWith(themesResponse(['kind' => 'praise', 'label' => 'New', 'summary' => 'x', 'review_ids' => [$this->reviews[0]->id]]));

    ExtractThemes::dispatchSync($refresh);

    expect($this->ai->requests)->toHaveCount(1)
        ->and($refresh->fresh()->themes_status)->toBe(ThemesStatus::Succeeded)
        ->and($this->subject->themes()->pluck('label')->all())->toBe(['New']);
});

it('extracts even with no new reviews when the subject has no themes yet', function () {
    $refresh = Ingestion::factory()->for($this->subject)->succeeded(0)->create(['themes_status' => ThemesStatus::Pending]);
    $this->ai->respondWith(themesResponse(['kind' => 'praise', 'label' => 'First', 'summary' => 'x', 'review_ids' => [$this->reviews[0]->id]]));

    ExtractThemes::dispatchSync($refresh);

    expect($this->ai->requests)->toHaveCount(1);
});

it('marks themes failed when the job dies unexpectedly', function () {
    $this->ingestion->update(['themes_status' => ThemesStatus::Running]);

    (new ExtractThemes($this->ingestion))->failed(new RuntimeException('Job timed out'));

    expect($this->ingestion->fresh()->themes_status)->toBe(ThemesStatus::Failed)
        ->and($this->ingestion->fresh()->themes_error)->toContain('stopped unexpectedly');
});

it('queues theme extraction after a successful ingestion', function () {
    Sleep::fake();
    Queue::fake([ExtractThemes::class]);
    Http::fake([feedUrl(1) => appleResponse(appStoreFixture('feed-us-page-1')), feedUrl(2) => appleResponse(appStoreFixture('feed-no-entries'))]);
    $subject = Subject::factory()->create(['external_id' => '284882215']);
    $ingestion = Ingestion::factory()->for($subject)->create();

    IngestReviews::dispatchSync($ingestion);

    expect($ingestion->fresh()->themes_status)->toBe(ThemesStatus::Pending);
    Queue::assertPushed(ExtractThemes::class, fn (ExtractThemes $job) => $job->ingestion->is($ingestion));
});

it('does not queue theme extraction after a failed ingestion', function () {
    Sleep::fake();
    Queue::fake([ExtractThemes::class]);
    Http::fake([feedUrl(1) => appleResponse('', 500)]);
    $subject = Subject::factory()->create(['external_id' => '284882215']);
    $ingestion = Ingestion::factory()->for($subject)->create();

    IngestReviews::dispatchSync($ingestion);

    expect($ingestion->fresh()->themes_status)->toBeNull();
    Queue::assertNotPushed(ExtractThemes::class);
});
