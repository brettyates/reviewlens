<?php

namespace App\Ai;

use App\Enums\AiPurpose;
use App\Models\AiCall;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * A global cap on AI spend per UTC day, summed from ai_calls.cost_usd. Once the day's spend
 * reaches it, new questions and theme extractions are refused before any API call.
 */
class DailySpendCap
{
    public const MESSAGE = 'ReviewLens has reached its daily AI budget. Please try again after midnight UTC.';

    public function cap(): float
    {
        return (float) config('ai.daily_spend_cap_usd');
    }

    public function spentToday(): float
    {
        $start = CarbonImmutable::now('UTC')->startOfDay();

        return (float) AiCall::query()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $start->addDay())
            ->sum('cost_usd');
    }

    public function reached(): bool
    {
        return $this->spentToday() >= $this->cap();
    }

    public function logRefusal(AiPurpose $purpose, ?int $subjectId = null): void
    {
        Log::warning('Daily AI spend cap reached; request refused without calling the API.', [
            'purpose' => $purpose->value,
            'subject_id' => $subjectId,
            'cap_usd' => $this->cap(),
            'spent_today_usd' => round($this->spentToday(), 6),
        ]);
    }
}
