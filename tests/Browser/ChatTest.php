<?php

use App\Enums\MessageOutcome;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\ThemesStatus;
use App\Http\Middleware\BlockBots;
use App\Models\Conversation;
use App\Models\Ingestion;
use App\Models\Message;
use App\Models\Review;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;

// Headless Chromium's user agent says "HeadlessChrome", which BlockBots rightly rejects (and
// the plugin's userAgent() option doesn't reach the page). The bot filter has its own tests
// (BlockBotsTest, AskQuestionRouteTest); here the browser stands in for an analyst.
beforeEach(fn () => $this->withoutMiddleware(BlockBots::class));

/**
 * A subject ready for questions: 25 reviews, the newest with a long unbroken body.
 *
 * @return array{0: Subject, 1: Collection<int, Review>}
 */
function seedChatSubject(): array
{
    $subject = Subject::factory()->create(['name' => 'Chatty App']);
    Ingestion::factory()->for($subject)->succeeded(25)->create(['themes_status' => ThemesStatus::Succeeded]);
    $reviews = collect(range(0, 24))->map(fn (int $i) => Review::factory()->for($subject)->create([
        'rating' => $i % 5 + 1,
        'title' => "Review title {$i}",
        'body' => "Review body {$i} ".str_repeat('Averyveryverylongtokenwithoutanyspaces', 3),
        'published_at' => now()->subDays($i),
    ]));

    return [$subject, $reviews];
}

function openChat(string $url, string $viewport): mixed
{
    [$width, $height] = VIEWPORTS[$viewport];
    $page = visit($url)->resize($width, $height)->refresh();

    if ($viewport === 'mobile') {
        $page->click('[role="tab"]:has-text("Chat")');
    }

    return $page;
}

it('asks, shows a cited answer, opens the cited review in a sheet and survives a reload', function (string $viewport) {
    [$subject, $reviews] = seedChatSubject();
    $cited = $reviews[0];
    $this->ai
        ->respondFor('analyst.md', [
            'in_scope' => true,
            'decline_category' => null,
            'answer_markdown' => "Reviewers mostly mention:\n\n- **Ads** in the feed [R{$cited->id}]\n- Long text ".str_repeat('Unbrokenanswertoken', 6),
            'cited_review_ids' => [$cited->id],
        ])
        ->respondFor('scope-check.md', ['verdict' => 'in_scope', 'category' => null, 'reason' => 'About the reviews.']);

    $page = openChat(route('subjects.show', $subject, false), $viewport);

    $page->assertVisible('[data-testid="chat-panel"]')
        ->assertSee('Ask about these reviews');

    // A question at the 500-character cap: the input stays on screen while typing.
    $page->fill('#question', str_repeat('Is the feed full of ads? ', 20));
    $page->assertSee('500/500');
    $inView = $page->script('() => { const r = document.querySelector("#question").getBoundingClientRect(); return r.top >= 0 && r.bottom <= window.innerHeight && r.left >= 0 && r.right <= document.documentElement.clientWidth; }');
    expect($inView)->toBeTrue('The question input is off screen.');
    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "chat-typing-{$viewport}");

    $page->fill('#question', 'What do reviewers complain about?')
        ->press('Ask')
        ->waitForText('Reviewers mostly mention')
        ->assertVisible('[data-testid="answer"]')
        ->assertSee('What do reviewers complain about?')
        ->assertCount('[data-testid="citation"]', 1);

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "chat-answer-{$viewport}");

    $conversation = Conversation::sole();
    expect($page->script('() => window.location.pathname'))->toBe(route('subjects.conversations.show', [$subject, $conversation], false));

    // Tap the citation: the review opens in a sheet (bottom on mobile, right on desktop).
    $page->click('[data-testid="citation"]')
        ->assertVisible('[data-testid="review-sheet"]')
        ->assertSee('Review body 0');

    $side = $page->attribute('[data-testid="review-sheet"]', 'data-side');
    expect($side)->toBe($viewport === 'mobile' ? 'bottom' : 'right');
    // Measured once the slide-in animation has finished.
    $fits = $page->script('async () => { const el = document.querySelector(\'[data-testid="review-sheet"]\'); await Promise.all(el.getAnimations().map((a) => a.finished)); const r = el.getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth + 1 && r.bottom <= window.innerHeight + 1; }');
    expect($fits)->toBeTrue('The review sheet is off screen.');
    $page->screenshot(filename: "chat-review-sheet-{$viewport}");

    $page->click('[aria-label="Close review"]')
        ->assertMissing('[data-testid="review-sheet"]');

    // Reload: the conversation is still there.
    $page = openChat(route('subjects.conversations.show', [$subject, $conversation], false), $viewport);
    $page->assertSee('What do reviewers complain about?')
        ->assertSee('Reviewers mostly mention')
        ->assertVisible('[data-testid="citation"]');
    assertNoHorizontalOverflow($page);
})->with(array_keys(VIEWPORTS));

it('shows a decline with its category', function (string $viewport) {
    [$subject] = seedChatSubject();
    $this->ai
        ->respondFor('analyst.md', ['in_scope' => false, 'decline_category' => 'other_platform', 'answer_markdown' => 'That’s about Google Play, and I only have the App Store reviews here. Try asking what reviewers here say about ads.', 'cited_review_ids' => []])
        ->respondFor('scope-check.md', ['verdict' => 'out_of_scope', 'category' => 'other_platform', 'reason' => 'Another platform.']);

    $page = openChat(route('subjects.show', $subject, false), $viewport);
    $page->fill('#question', 'What do Google Play reviews say?')
        ->press('Ask')
        ->waitForText('only have the App Store reviews')
        ->assertVisible('[data-testid="decline"]')
        ->assertSee('Outside these reviews · Other platforms')
        ->assertMissing('[data-testid="citation"]');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "chat-decline-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('shows a pending answer and picks it up by polling', function () {
    Queue::fake();
    [$subject, $reviews] = seedChatSubject();
    $conversation = Conversation::factory()->for($subject)->create();
    Message::factory()->for($conversation)->create(['content' => 'How many 1-star reviews?']);
    $pending = Message::factory()->pending()->for($conversation)->create();

    $page = openChat(route('subjects.conversations.show', [$subject, $conversation], false), 'mobile');
    $page->assertVisible('[data-testid="answer-pending"]')
        ->assertSee('Reading 25 reviews');
    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: 'chat-pending-mobile');

    $pending->update(['status' => MessageStatus::Done, 'outcome' => MessageOutcome::Answered, 'content' => "Five reviews give 1 star [R{$reviews[4]->id}].", 'cited_review_ids' => [$reviews[4]->id]]);

    $page->waitForText('Five reviews give 1 star')
        ->assertMissing('[data-testid="answer-pending"]');
});

it('lists this browser’s earlier conversations and starts a new one', function () {
    [$subject] = seedChatSubject();
    $first = Conversation::factory()->for($subject)->create();
    Message::factory()->for($first)->create(['role' => MessageRole::User, 'content' => 'First conversation question']);
    $second = Conversation::factory()->for($subject)->create();
    Message::factory()->for($second)->create(['role' => MessageRole::User, 'content' => 'Second conversation question']);

    // Both visits in one browser tab, so they share localStorage.
    $page = openChat(route('subjects.conversations.show', [$subject, $first], false), 'desktop');
    $page->navigate(route('subjects.conversations.show', [$subject, $second], false))
        ->waitForText('Second conversation question');

    $page->assertSee('Your conversations (1)')
        ->click('details > summary')
        ->assertSee('First conversation question')
        ->click('New conversation')
        ->waitForText('Answers come only from');

    assertNoHorizontalOverflow($page);
});
