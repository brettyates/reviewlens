<?php

use App\Ai\DailySpendCap;
use App\Enums\IngestionStatus;
use App\Enums\MessageOutcome;
use App\Enums\MessageStatus;
use App\Enums\ThemesStatus;
use App\Models\AiCall;
use App\Models\Conversation;
use App\Models\Ingestion;
use App\Models\Message;
use App\Models\Review;
use App\Models\Subject;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    $this->subject = Subject::factory()->create();
    Ingestion::factory()->for($this->subject)->succeeded(2)->create(['themes_status' => ThemesStatus::Succeeded]);
    $this->reviews = Review::factory()->count(2)->for($this->subject)->create();
});

function askRoute(Subject $subject, string $question, ?Conversation $conversation = null, string $ip = '203.0.113.5', string $ua = CHROME_UA): TestResponse
{
    $url = $conversation === null
        ? route('subjects.conversations.store', $subject)
        : route('subjects.conversations.messages.store', [$subject, $conversation]);

    return test()->withHeaders(['User-Agent' => $ua, 'X-Forwarded-For' => $ip])->post($url, ['question' => $question]);
}

it('starts a conversation with a pending answer and redirects to its shareable URL', function () {
    $response = askRoute($this->subject, '  What do reviewers complain about?  ');

    $conversation = Conversation::sole();
    $response->assertRedirect(route('subjects.conversations.show', [$this->subject, $conversation]));

    $messages = $conversation->messages()->get();
    expect($messages)->toHaveCount(2)
        ->and($messages[0]->content)->toBe('What do reviewers complain about?')
        ->and($messages[1]->status)->toBe(MessageStatus::Pending)
        ->and($conversation->uuid)->toMatch('/^[0-9a-f-]{36}$/');
});

it('accepts a 500-character question and rejects 501 characters or a blank one', function () {
    askRoute($this->subject, str_repeat('a', 500))->assertRedirect()->assertSessionHasNoErrors();
    askRoute($this->subject, str_repeat('a', 501))->assertSessionHasErrors(['question' => 'Keep questions to 500 characters.']);
    askRoute($this->subject, '   ')->assertSessionHasErrors('question');

    expect(Conversation::count())->toBe(1);
});

it('refuses a follow-up while an answer is pending', function () {
    askRoute($this->subject, 'First?');
    $conversation = Conversation::sole();

    askRoute($this->subject, 'Second?', $conversation)
        ->assertSessionHasErrors(['question' => 'Wait for the current answer before asking again.']);

    expect($conversation->messages()->count())->toBe(2);
});

it('adds a follow-up once the answer is in', function () {
    askRoute($this->subject, 'First?');
    $conversation = Conversation::sole();
    $conversation->messages()->where('status', MessageStatus::Pending)->update(['status' => MessageStatus::Done, 'outcome' => MessageOutcome::Answered, 'content' => 'Answer']);

    askRoute($this->subject, 'Second?', $conversation)
        ->assertRedirect(route('subjects.conversations.show', [$this->subject, $conversation]));

    expect($conversation->messages()->count())->toBe(4);
});

it('needs at least one review and no running ingestion', function () {
    $empty = Subject::factory()->create();
    askRoute($empty, 'Anything?')->assertSessionHasErrors(['question' => 'There are no reviews to ask about yet.']);

    Ingestion::factory()->for($this->subject)->create(['status' => IngestionStatus::Running]);
    askRoute($this->subject, 'Anything?')->assertSessionHasErrors('question');

    expect(Conversation::count())->toBe(0);
});

it('refuses new questions once the daily spend cap is reached, without starting an answer', function () {
    config(['ai.daily_spend_cap_usd' => 0.5]);
    AiCall::forceCreate(aiCallRow(cost: '0.300000'));
    askRoute($this->subject, 'Under the cap?')->assertSessionHasNoErrors();

    AiCall::forceCreate(aiCallRow(cost: '0.250000'));
    askRoute($this->subject, 'Over the cap?')->assertSessionHasErrors(['question' => DailySpendCap::MESSAGE]);

    expect(Conversation::count())->toBe(1);
});

it('counts only the current UTC day toward the cap', function () {
    config(['ai.daily_spend_cap_usd' => 0.5]);
    $this->travelTo(now('UTC')->setTime(0, 30));
    AiCall::forceCreate(aiCallRow(cost: '5.000000', at: now('UTC')->subHour()));

    expect(app(DailySpendCap::class)->reached())->toBeFalse();
    askRoute($this->subject, 'New day?')->assertSessionHasNoErrors();
});

it('allows 20 questions an hour per IP and answers the 21st with a 429 page', function () {
    foreach (range(1, 20) as $n) {
        askRoute($this->subject, "Question {$n}?")->assertRedirect();
    }

    askRoute($this->subject, 'One too many?')
        ->assertStatus(429)
        ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 429));

    askRoute($this->subject, 'Another IP?', ip: '198.51.100.7')->assertRedirect();
    expect(Conversation::count())->toBe(21);
});

it('blocks bots and scripted clients on the ask routes', function (string $ua) {
    askRoute($this->subject, 'Hello?', ua: $ua)->assertForbidden();
    askRoute($this->subject, 'Hello?', Conversation::factory()->for($this->subject)->create(), ua: $ua)->assertForbidden();

    expect(Message::count())->toBe(0);
})->with(['curl' => 'curl/8.7.1', 'empty' => '', 'python' => 'python-requests/2.32.3']);

it('shows a saved conversation at its URL after a reload, with cited reviews', function () {
    $conversation = Conversation::factory()->for($this->subject)->create();
    $cited = $this->reviews[0];
    Message::factory()->for($conversation)->create(['content' => 'What do people complain about?']);
    Message::factory()->assistant()->for($conversation)->create(['content' => "Ads [R{$cited->id}].", 'cited_review_ids' => [$cited->id]]);

    $this->get(route('subjects.conversations.show', [$this->subject, $conversation]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('subjects/show')
            ->where('questionMaxChars', 500)
            ->where('conversation.uuid', $conversation->uuid)
            ->where('conversation.pending', false)
            ->has('conversation.messages', 2)
            ->where('conversation.messages.0.role', 'user')
            ->where('conversation.messages.1.content', "Ads [R{$cited->id}].")
            ->where('conversation.messages.1.cited_review_ids', [$cited->id])
            ->where("conversation.reviews.{$cited->id}.body", $cited->body)
            ->missing('conversation.messages.1.guard')
            ->missing('conversation.messages.1.total_cost_usd'));
});

it('404s a conversation under another subject’s URL', function () {
    $conversation = Conversation::factory()->for($this->subject)->create();
    $other = Subject::factory()->create();

    $this->get(route('subjects.conversations.show', [$other, $conversation]))->assertNotFound();
    $this->get("/subjects/{$this->subject->id}/conversations/{$conversation->id}")->assertNotFound();
});

it('has no conversation prop on the plain subject page', function () {
    $this->get(route('subjects.show', $this->subject))
        ->assertInertia(fn (Assert $page) => $page->where('conversation', null));
});
