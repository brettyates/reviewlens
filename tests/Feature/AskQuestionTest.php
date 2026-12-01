<?php

use App\Ai\AiCallRecorder;
use App\Ai\Contracts\AiClient;
use App\Ai\DailySpendCap;
use App\Chat\AskQuestion;
use App\Chat\CitationFilter;
use App\Chat\GuardDecision;
use App\Chat\StartAnswer;
use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Enums\DeclineCategory;
use App\Enums\MessageOutcome;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\ThemesStatus;
use App\Jobs\AnswerQuestion;
use App\Models\AiCall;
use App\Models\Conversation;
use App\Models\Ingestion;
use App\Models\Message;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->subject = Subject::factory()->create(['name' => 'Fixture App']);
    $this->ingestion = Ingestion::factory()->for($this->subject)->succeeded(3)->create(['themes_status' => ThemesStatus::Succeeded]);
    $this->reviews = Review::factory()->count(3)->for($this->subject)->sequence(
        ['body' => 'BODY-ONE too many ads in my feed', 'published_at' => now()->subDays(3)],
        ['body' => 'BODY-TWO banned for no reason', 'published_at' => now()->subDays(2)],
        ['body' => 'BODY-THREE love keeping up with family', 'published_at' => now()->subDay()],
    )->create();
    $this->foreign = Review::factory()->create(['body' => 'BODY-FOREIGN']);
    Theme::factory()->for($this->subject)->create(['label' => 'Too many ads', 'review_ids' => [$this->reviews[0]->id], 'review_count' => 1]);
    $this->conversation = Conversation::factory()->for($this->subject)->create();
});

function answerJson(bool $inScope, ?string $category, string $answer, array $ids = []): array
{
    return ['in_scope' => $inScope, 'decline_category' => $category, 'answer_markdown' => $answer, 'cited_review_ids' => $ids];
}

function scopeJson(string $verdict, ?string $category = null): array
{
    return ['verdict' => $verdict, 'category' => $category, 'reason' => 'Because.'];
}

function ask(Conversation $conversation, string $question = 'What do reviewers complain about?'): Message
{
    return StartAnswer::for($conversation, $question)->refresh();
}

it('answers when both layers say in scope, with valid citations only', function () {
    [$one, $two] = [$this->reviews[0]->id, $this->reviews[1]->id];
    $this->ai->respondFor('analyst.md', answerJson(true, null, "Ads [R{$one}] and bans [R{$two}] [R{$this->foreign->id}] [R999999].", [$one, $two, $this->foreign->id, 999_999]))
        ->respondFor('scope-check.md', scopeJson('in_scope'));

    $message = ask($this->conversation);

    expect($message->status)->toBe(MessageStatus::Done)
        ->and($message->outcome)->toBe(MessageOutcome::Answered)
        ->and($message->content)->toBe("Ads [R{$one}] and bans [R{$two}].")
        ->and($message->cited_review_ids)->toBe([$one, $two])
        ->and($message->decline_category)->toBeNull()
        ->and($message->guard['agreed'])->toBeTrue()
        ->and($message->guard['decided_by'])->toBe('both')
        ->and($message->guard['answer']['in_scope'])->toBeTrue()
        ->and($message->guard['scope_check']['verdict'])->toBe('in_scope');
});

it('adds a note when an answer is left with no valid citation', function () {
    $this->ai->respondFor('analyst.md', answerJson(true, null, "Everyone agrees [R{$this->foreign->id}].", [$this->foreign->id]))
        ->respondFor('scope-check.md', scopeJson('in_scope'));

    $message = ask($this->conversation);

    expect($message->outcome)->toBe(MessageOutcome::Answered)
        ->and($message->cited_review_ids)->toBe([])
        ->and($message->content)->toEndWith(CitationFilter::NO_CITATIONS_NOTE)
        ->and($message->content)->not->toContain((string) $this->foreign->id);
});

// The matrix end to end: what is stored and shown for each pair of layer results.
dataset('end to end', [
    'in / unsure → answer' => [fn () => ['respondFor', answerJson(true, null, 'Ads [R%1$d].', ['%1$d'])], fn () => ['respondFor', scopeJson('unsure')], MessageStatus::Done, MessageOutcome::Answered, null],
    'in / out → Haiku decline' => [fn () => ['respondFor', answerJson(true, null, 'Ads [R%1$d].', ['%1$d'])], fn () => ['respondFor', scopeJson('out_of_scope', 'competitor')], MessageStatus::Done, MessageOutcome::Declined, DeclineCategory::Competitor],
    'out / in → answer-model decline' => [fn () => ['respondFor', answerJson(false, 'other_platform', 'Only App Store reviews here.')], fn () => ['respondFor', scopeJson('in_scope')], MessageStatus::Done, MessageOutcome::Declined, DeclineCategory::OtherPlatform],
    'out / out → decline' => [fn () => ['respondFor', answerJson(false, 'general_knowledge', 'Not in the reviews.')], fn () => ['respondFor', scopeJson('out_of_scope', 'general_knowledge')], MessageStatus::Done, MessageOutcome::Declined, DeclineCategory::GeneralKnowledge],
    'refused / in → decline' => [fn () => ['refuse', 'cyber'], fn () => ['respondFor', scopeJson('in_scope')], MessageStatus::Done, MessageOutcome::Declined, DeclineCategory::OffTopic],
    'error / in → failure' => [fn () => ['fail', 'HTTP 529'], fn () => ['respondFor', scopeJson('in_scope')], MessageStatus::Failed, null, null],
    'error / out → decline' => [fn () => ['fail', 'HTTP 529'], fn () => ['respondFor', scopeJson('out_of_scope', 'other_platform')], MessageStatus::Done, MessageOutcome::Declined, DeclineCategory::OtherPlatform],
    'in / error → failure' => [fn () => ['respondFor', answerJson(true, null, 'Ads [R%1$d].', ['%1$d'])], fn () => ['fail', 'HTTP 500'], MessageStatus::Failed, null, null],
    'in / refused → failure' => [fn () => ['respondFor', answerJson(true, null, 'Ads [R%1$d].', ['%1$d'])], fn () => ['refuse', 'cyber'], MessageStatus::Failed, null, null],
    'bad JSON / in → failure' => [fn () => ['respondFor', ['unexpected' => true]], fn () => ['respondFor', scopeJson('in_scope')], MessageStatus::Failed, null, null],
]);

it('stores the outcome for each pair of layer results', function (Closure $analyst, Closure $scope, MessageStatus $status, ?MessageOutcome $outcome, ?DeclineCategory $category) {
    $id = $this->reviews[0]->id;
    $queue = function (string $file, array $spec) use ($id): void {
        [$kind, $value] = $spec;

        match ($kind) {
            'refuse' => $this->ai->respondFor($file, null, refuse: $value),
            'fail' => $this->ai->respondFor($file, null, fail: $value),
            default => $this->ai->respondFor($file, json_decode(str_replace(['"%1$d"', '%1$d'], [(string) $id, (string) $id], (string) json_encode($value)), true)),
        };
    };
    $queue('analyst.md', $analyst());
    $queue('scope-check.md', $scope());

    $message = ask($this->conversation);

    expect($message->status)->toBe($status)
        ->and($message->outcome)->toBe($outcome)
        ->and($message->decline_category)->toBe($category)
        ->and($message->guard)->toHaveKeys(['answer', 'scope_check', 'agreed', 'decided_by']);

    if ($status === MessageStatus::Failed) {
        expect($message->content)->toBe(GuardDecision::FAILURE_TEXT)
            ->and($message->cited_review_ids)->toBe([]);
    }

    if ($outcome === MessageOutcome::Declined) {
        expect($message->cited_review_ids)->toBe([])
            ->and($message->content)->not->toContain('[R');
    }
})->with('end to end');

it('sends the answer model the reviews block with a cache breakpoint, and the scope check no review text', function () {
    $this->ai->respondFor('analyst.md', answerJson(true, null, 'x [R'.$this->reviews[0]->id.']', [$this->reviews[0]->id]))
        ->respondFor('scope-check.md', scopeJson('in_scope'));

    $message = ask($this->conversation, 'What do reviewers complain about?');

    [$answer] = $this->ai->requestsFor('analyst.md');
    [$scope] = $this->ai->requestsFor('scope-check.md');

    expect($answer->purpose)->toBe(AiPurpose::Answer)
        ->and($answer->model)->toBe('claude-sonnet-5-5')
        ->and($answer->effort)->toBe('medium')
        ->and($answer->cacheReviews)->toBeTrue()
        ->and($answer->reviews->reviewIds())->toEqualCanonicalizing($this->reviews->pluck('id')->all())
        ->and($answer->reviews->text())->toContain('<reviews total="3" included="3">')
        ->and($answer->systemPrompt)->not->toContain('BODY-')
        ->and($answer->messages)->toBe([['role' => 'user', 'content' => 'What do reviewers complain about?']])
        ->and($answer->messageId)->toBe($message->id)
        ->and($answer->conversationId)->toBe($this->conversation->id)
        ->and($answer->subjectId)->toBe($this->subject->id);

    expect($scope->purpose)->toBe(AiPurpose::ScopeCheck)
        ->and($scope->model)->toBe('claude-haiku-5-5')
        ->and($scope->reviews)->toBeNull()
        ->and($scope->cacheReviews)->toBeFalse()
        ->and($scope->systemPrompt)->toContain('Fixture App')
        ->and($scope->systemPrompt)->toContain('Too many ads')
        ->and($scope->systemPrompt.json_encode($scope->messages))->not->toContain('BODY-')
        ->and($scope->messages[0]['content'])->toContain('<question>What do reviewers complain about?</question>')
        ->and($scope->messageId)->toBe($message->id);
});

it('sends at most 20 prior turns to the answer model and 4 to the scope check', function () {
    foreach (range(1, 12) as $n) {
        Message::factory()->for($this->conversation)->create(['content' => "Question {$n}"]);
        Message::factory()->assistant()->for($this->conversation)->create(['content' => "Answer {$n}"]);
    }
    // A failed answer is left out, with its question.
    Message::factory()->for($this->conversation)->create(['content' => 'Question failed']);
    Message::factory()->for($this->conversation)->create(['role' => MessageRole::Assistant, 'status' => MessageStatus::Failed, 'content' => 'Couldn’t answer']);

    $this->ai->respondFor('analyst.md', answerJson(true, null, 'x [R'.$this->reviews[0]->id.']', [$this->reviews[0]->id]))
        ->respondFor('scope-check.md', scopeJson('in_scope'));

    ask($this->conversation, 'Latest question');

    $answer = $this->ai->requestsFor('analyst.md')[0];
    $scope = $this->ai->requestsFor('scope-check.md')[0];

    expect($answer->messages)->toHaveCount(21)
        ->and($answer->messages[0])->toBe(['role' => 'user', 'content' => 'Question 3'])
        ->and($answer->messages[19])->toBe(['role' => 'assistant', 'content' => 'Answer 12'])
        ->and($answer->messages[20])->toBe(['role' => 'user', 'content' => 'Latest question'])
        ->and(json_encode($answer->messages))->not->toContain('Question failed')
        ->and($scope->messages[0]['content'])->toContain('Question 11')
        ->and($scope->messages[0]['content'])->not->toContain('Question 10');
});

it('writes two ai_calls rows per question, linked to the message, whose costs sum to the message total', function () {
    $this->app->instance(AiClient::class, app(AiCallRecorder::class));
    $id = $this->reviews[0]->id;

    // The sync concurrency driver runs the answer call first, then the scope check.
    $this->anthropic
        ->queue(anthropicMessage('claude-sonnet-5-5', answerJson(true, null, "Ads [R{$id}].", [$id]), input: 300, cacheWrite: 60_000, output: 1_500))
        ->queue(anthropicMessage('claude-haiku-5-5', scopeJson('in_scope'), input: 800, output: 200));

    $message = ask($this->conversation);

    $calls = AiCall::query()->orderBy('id')->get();
    expect($calls)->toHaveCount(2)
        ->and($calls->pluck('purpose')->all())->toBe([AiPurpose::Answer, AiPurpose::ScopeCheck])
        ->and($calls->pluck('message_id')->unique()->all())->toBe([$message->id])
        ->and($calls->pluck('conversation_id')->unique()->all())->toBe([$this->conversation->id])
        // Sonnet: 300 × $2 + 60,000 × $2.50 + 1,500 × $10 = $0.165600; Haiku: 800 × $0.10 + 200 × $0.50 = $0.000180.
        ->and($calls[0]->cost_usd)->toBe('0.165600')
        ->and($calls[1]->cost_usd)->toBe('0.000180')
        ->and($message->total_cost_usd)->toBe('0.165780')
        ->and($message->outcome)->toBe(MessageOutcome::Answered);

    // The answer request carries the cache breakpoint on the reviews block only.
    $body = json_decode((string) $this->anthropic->requests[0]->getBody(), true);
    expect($body['system'][1]['cache_control'])->toBe(['type' => 'ephemeral'])
        ->and($body['system'][0])->not->toHaveKey('cache_control')
        ->and(json_encode($body['messages']))->not->toContain('cache_control');
});

it('counts a failed call in the message total', function () {
    $this->app->instance(AiClient::class, app(AiCallRecorder::class));

    $this->anthropic
        ->queue(anthropicResponse('overloaded', 529))
        ->queue(anthropicMessage('claude-haiku-5-5', scopeJson('in_scope'), input: 800, output: 200));

    $message = ask($this->conversation);

    expect(AiCall::count())->toBe(2)
        ->and(AiCall::where('status', AiCallStatus::Error)->count())->toBe(1)
        ->and($message->status)->toBe(MessageStatus::Failed)
        ->and($message->total_cost_usd)->toBe('0.000180');
});

it('logs both calls with purpose eval for an eval run', function () {
    $this->ai->respondFor('analyst.md', answerJson(false, 'off_topic', 'No.'))
        ->respondFor('scope-check.md', scopeJson('out_of_scope', 'off_topic'));
    Queue::fake();
    $pending = StartAnswer::for($this->conversation, 'Write a poem');

    app(AskQuestion::class)->handle($pending, eval: true);

    expect(collect($this->ai->requests)->pluck('purpose')->unique()->all())->toBe([AiPurpose::Eval]);
});

it('refuses without calling the API once the daily spend cap is reached', function () {
    Log::spy();
    config(['ai.daily_spend_cap_usd' => 1.0]);
    AiCall::forceCreate(aiCallRow(cost: '1.000000'));
    Queue::fake();
    $pending = StartAnswer::for($this->conversation, 'What do reviewers say?');

    $message = app(AskQuestion::class)->handle($pending);

    expect($this->ai->requests)->toBe([])
        ->and($message->status)->toBe(MessageStatus::Failed)
        ->and($message->content)->toBe(DailySpendCap::MESSAGE);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $text) => str_contains($text, 'Daily AI spend cap reached'));
});

it('marks the message failed when the job dies', function () {
    Queue::fake();
    $pending = StartAnswer::for($this->conversation, 'Q');

    (new AnswerQuestion($pending))->failed(new RuntimeException('timeout'));

    expect($pending->fresh()->status)->toBe(MessageStatus::Failed)
        ->and($pending->fresh()->content)->toBe(GuardDecision::FAILURE_TEXT);
});

it('queues the answer on the chat queue', function () {
    Queue::fake();

    StartAnswer::for($this->conversation, 'Q');

    Queue::assertPushedOn('chat', AnswerQuestion::class);
});
