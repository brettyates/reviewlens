<?php

use App\Ai\DailySpendCap;
use App\Enums\AiPurpose;
use App\Enums\ThemesStatus;
use App\Models\AiCall;
use App\Models\Conversation;
use App\Models\Ingestion;
use App\Models\Message;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;
use App\Reviews\SubjectRefreshLimit;

/**
 * A finished subject with every kind of dependent row, and ai_calls linked to each of them.
 */
function historySubject(string $externalId = '284882215', string $locale = 'us'): Subject
{
    $subject = Subject::factory()->create(['external_id' => $externalId, 'locale' => $locale]);
    $ingestion = Ingestion::factory()->for($subject)->succeeded(3)->create(['themes_status' => ThemesStatus::Succeeded]);
    Review::factory()->count(3)->for($subject)->create();
    Theme::factory()->for($subject)->create(['ingestion_id' => $ingestion->id]);
    $conversation = Conversation::factory()->for($subject)->create();
    Message::factory()->for($conversation)->create();
    $answer = Message::factory()->assistant()->for($conversation)->create();

    AiCall::forceCreate([...aiCallRow(cost: '0.300000', purpose: AiPurpose::Themes), 'subject_id' => $subject->id, 'ingestion_id' => $ingestion->id]);
    AiCall::forceCreate([...aiCallRow(cost: '0.050000', messageId: $answer->id), 'subject_id' => $subject->id, 'conversation_id' => $conversation->id]);

    return $subject;
}

it('deletes every subject-scoped row, keeps ai_calls and their totals, and clears refresh limits', function () {
    $a = historySubject('111111111');
    $b = historySubject('222222222');
    AiCall::forceCreate(aiCallRow(cost: '1.000000'));
    SubjectRefreshLimit::hit($a);
    expect(SubjectRefreshLimit::retryAfter($a))->not->toBeNull();

    $calls = AiCall::count();
    $total = (string) AiCall::sum('cost_usd');
    $spentToday = app(DailySpendCap::class)->spentToday();

    $this->artisan('reviewlens:clear-history', ['--force' => true])
        ->expectsOutputToContain('Deleted 2 apps, 6 reviews, 2 ingestions, 2 themes, 2 conversations, 4 messages, 4 ai_calls unlinked (kept)')
        ->assertSuccessful();

    foreach ([Subject::class, Review::class, Ingestion::class, Theme::class, Conversation::class, Message::class] as $model) {
        expect($model::count())->toBe(0, $model);
    }

    expect(AiCall::count())->toBe($calls)
        ->and((string) AiCall::sum('cost_usd'))->toBe($total)
        ->and(app(DailySpendCap::class)->spentToday())->toBe($spentToday)
        ->and(AiCall::whereNotNull('subject_id')->orWhereNotNull('ingestion_id')->orWhereNotNull('conversation_id')->orWhereNotNull('message_id')->count())->toBe(0)
        ->and(SubjectRefreshLimit::retryAfter($a))->toBeNull()
        ->and($b->exists)->toBeTrue();
});

it('clears one app by provider subject ID across its storefronts, leaving the others', function () {
    historySubject('111111111', 'us');
    historySubject('111111111', 'gb');
    $other = historySubject('222222222');

    $this->artisan('reviewlens:clear-history', ['--subject' => '111111111', '--force' => true])
        ->expectsOutputToContain('Deleted 2 apps, 6 reviews')
        ->assertSuccessful();

    expect(Subject::pluck('id')->all())->toBe([$other->id])
        ->and($other->reviews()->count())->toBe(3)
        ->and($other->ingestions()->count())->toBe(1)
        ->and($other->themes()->count())->toBe(1)
        ->and($other->conversations()->count())->toBe(1)
        ->and(Message::count())->toBe(2)
        ->and(AiCall::where('subject_id', $other->id)->count())->toBe(2)
        ->and(AiCall::count())->toBe(6);
});

it('clears one app by database ID', function () {
    $gone = historySubject('111111111');
    $kept = historySubject('222222222');

    $this->artisan('reviewlens:clear-history', ['--subject' => (string) $gone->id, '--force' => true])->assertSuccessful();

    expect(Subject::pluck('id')->all())->toBe([$kept->id]);
});

it('fails when --subject matches no saved app', function () {
    historySubject();

    $this->artisan('reviewlens:clear-history', ['--subject' => '999999999', '--force' => true])
        ->expectsOutputToContain('No saved app matches')
        ->assertFailed();

    expect(Subject::count())->toBe(1);
});

it('states what it will delete and deletes nothing when the confirmation is declined', function () {
    historySubject();

    $this->artisan('reviewlens:clear-history')
        ->expectsOutputToContain('This deletes 1 apps, 3 reviews, 1 ingestions, 1 themes, 1 conversations, 2 messages, 2 ai_calls unlinked (kept)')
        ->expectsConfirmation('Delete them?', 'no')
        ->expectsOutput('Nothing deleted.')
        ->assertFailed();

    expect(Subject::count())->toBe(1)
        ->and(Review::count())->toBe(3)
        ->and(Message::count())->toBe(2)
        ->and(AiCall::whereNotNull('subject_id')->count())->toBe(2);
});

it('deletes after an interactive yes', function () {
    historySubject();

    $this->artisan('reviewlens:clear-history')
        ->expectsConfirmation('Delete them?', 'yes')
        ->assertSuccessful();

    expect(Subject::count())->toBe(0)->and(AiCall::count())->toBe(2);
});

it('refuses while work is queued or running unless forced', function (Closure $makeActive, string $what) {
    $subject = historySubject();
    $makeActive($subject);

    $this->artisan('reviewlens:clear-history')
        ->expectsOutputToContain("Work is still queued or running: {$what}")
        ->assertFailed();

    expect(Subject::count())->toBe(1);

    $this->artisan('reviewlens:clear-history', ['--force' => true])
        ->expectsOutputToContain('Clearing anyway (--force)')
        ->assertSuccessful();

    expect(Subject::count())->toBe(0);
})->with([
    'queued ingestion' => [fn (Subject $s) => Ingestion::factory()->for($s)->create(), '1 ingestions, 0 theme extractions, 0 answers'],
    'running ingestion' => [fn (Subject $s) => Ingestion::factory()->for($s)->running()->create(), '1 ingestions, 0 theme extractions, 0 answers'],
    'pending themes' => [fn (Subject $s) => $s->ingestions()->update(['themes_status' => ThemesStatus::Pending]), '0 ingestions, 1 theme extractions, 0 answers'],
    'pending answer' => [fn (Subject $s) => Message::factory()->pending()->for($s->conversations()->sole())->create(), '0 ingestions, 0 theme extractions, 1 answers'],
]);

it('only checks the targeted app for running work in single-app mode', function () {
    historySubject('111111111');
    $busy = historySubject('222222222');
    Ingestion::factory()->for($busy)->running()->create();

    $this->artisan('reviewlens:clear-history', ['--subject' => '111111111', '--force' => false])
        ->expectsConfirmation('Delete them?', 'yes')
        ->assertSuccessful();

    expect(Subject::pluck('id')->all())->toBe([$busy->id]);
});

it('says so when there is nothing to clear', function () {
    $this->artisan('reviewlens:clear-history')
        ->expectsOutput('No saved apps; nothing to clear.')
        ->assertSuccessful();
});
