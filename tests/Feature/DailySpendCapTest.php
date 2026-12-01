<?php

use App\Ai\DailySpendCap;
use App\Ai\ThemeExtractor;
use App\Enums\ThemesStatus;
use App\Models\AiCall;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;
use Illuminate\Support\Facades\Log;

it('defaults to $10 a day and sums only today’s ai_calls (UTC)', function () {
    $this->travelTo(now('UTC')->setTime(12, 0));
    AiCall::forceCreate(aiCallRow(cost: '2.500000'));
    AiCall::forceCreate(aiCallRow(cost: '1.250000'));
    AiCall::forceCreate(aiCallRow(cost: '9.000000', at: now('UTC')->subDay()));
    AiCall::forceCreate([...aiCallRow(), 'cost_usd' => null]);

    $cap = app(DailySpendCap::class);

    expect(config('ai.daily_spend_cap_usd'))->toBe(10.0)
        ->and($cap->spentToday())->toBe(3.75)
        ->and($cap->reached())->toBeFalse();

    AiCall::forceCreate(aiCallRow(cost: '6.250000'));
    expect($cap->reached())->toBeTrue();
});

it('refuses a new theme extraction without calling the API, keeping the old themes, and logs it', function () {
    Log::spy();
    config(['ai.daily_spend_cap_usd' => 1.0]);
    AiCall::forceCreate(aiCallRow(cost: '1.000000'));
    $subject = Subject::factory()->create();
    $ingestion = Ingestion::factory()->for($subject)->succeeded(2)->create(['themes_status' => ThemesStatus::Pending]);
    Review::factory()->count(2)->for($subject)->create();
    $old = Theme::factory()->for($subject)->create(['label' => 'Old']);

    $status = app(ThemeExtractor::class)->extract($ingestion);

    expect($status)->toBe(ThemesStatus::Failed)
        ->and($ingestion->fresh()->themes_error)->toBe(DailySpendCap::MESSAGE)
        ->and($this->ai->requests)->toBe([])
        ->and($subject->themes()->pluck('id')->all())->toBe([$old->id]);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $text, array $context) => str_contains($text, 'Daily AI spend cap reached') && $context['purpose'] === 'themes');
});
