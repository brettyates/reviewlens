<?php

use App\Enums\AiPurpose;
use App\Enums\MessageRole;
use App\Models\AiCall;
use App\Models\Conversation;
use App\Models\Message;
use Inertia\Testing\AssertableInertia as Assert;

it('shows totals by purpose, by UTC day and per question that match the ai_calls rows', function () {
    $this->travelTo(now('UTC')->setTime(15, 0));
    $conversation = Conversation::factory()->create();
    $first = Message::factory()->for($conversation)->create(['role' => MessageRole::Assistant, 'total_cost_usd' => '0.200000']);
    $second = Message::factory()->for($conversation)->create(['role' => MessageRole::Assistant, 'total_cost_usd' => '0.040000']);
    Message::factory()->pending()->for($conversation)->create(['total_cost_usd' => null]);

    AiCall::forceCreate(aiCallRow('0.190000', AiPurpose::Answer, messageId: $first->id));
    AiCall::forceCreate(aiCallRow('0.010000', AiPurpose::ScopeCheck, messageId: $first->id));
    AiCall::forceCreate(aiCallRow('0.039700', AiPurpose::Answer, now('UTC')->subDay(), $second->id));
    AiCall::forceCreate(aiCallRow('0.000300', AiPurpose::ScopeCheck, now('UTC')->subDay(), $second->id));
    AiCall::forceCreate(aiCallRow('0.180000', AiPurpose::Themes, now('UTC')->subDays(2)));
    AiCall::forceCreate(aiCallRow('0.800000', AiPurpose::Eval, now('UTC')->subDays(2)));
    // Outside the 30-day window: in the totals, not in the daily rows.
    AiCall::forceCreate(aiCallRow('1.000000', AiPurpose::Themes, now('UTC')->subDays(40)));

    $today = now('UTC')->format('Y-m-d');
    $yesterday = now('UTC')->subDay()->format('Y-m-d');

    $this->get(route('usage'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('usage')
            ->where('usage.totals.calls', 7)
            ->where('usage.totals.cost', 2.22)
            ->where('usage.by_purpose', [
                ['purpose' => 'answer', 'calls' => 2, 'cost' => 0.2297],
                ['purpose' => 'scope_check', 'calls' => 2, 'cost' => 0.0103],
                ['purpose' => 'themes', 'calls' => 2, 'cost' => 1.18],
                ['purpose' => 'eval', 'calls' => 1, 'cost' => 0.8],
            ])
            ->has('usage.by_day', 3)
            ->where('usage.by_day.0.day', $today)
            ->where('usage.by_day.0.cost', 0.2)
            ->where('usage.by_day.0.calls', 2)
            ->where('usage.by_day.0.by_purpose.answer', 0.19)
            ->where('usage.by_day.1.day', $yesterday)
            ->where('usage.by_day.1.cost', 0.04)
            ->where('usage.by_day.2.cost', 0.98)
            ->where('usage.questions.count', 2)
            ->where('usage.questions.average_cost', 0.12)
            ->where('usage.today.spent', 0.2)
            ->where('usage.today.cap', 10));
});

it('never exposes prompts or responses', function () {
    AiCall::forceCreate(aiCallRow());

    $response = $this->get(route('usage'));

    $response->assertOk()
        ->assertDontSee('SECRET-PROMPT-TEXT')
        ->assertDontSee('SECRET-RESPONSE-TEXT');
});

it('shows an empty state with no calls', function () {
    $this->get(route('usage'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('usage.totals.calls', 0)
            ->where('usage.by_day', [])
            ->where('usage.questions.average_cost', null));
});
