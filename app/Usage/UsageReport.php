<?php

namespace App\Usage;

use App\Ai\DailySpendCap;
use App\Enums\AiPurpose;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\AiCall;
use App\Models\Message;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * AI spend totals from ai_calls: overall, by purpose, by UTC day, and per question. Totals
 * only; never prompts or responses.
 */
class UsageReport
{
    public const DAYS = 30;

    public function __construct(private readonly DailySpendCap $cap) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $purposes = array_map(fn (AiPurpose $purpose) => $purpose->value, AiPurpose::cases());

        $byPurpose = AiCall::query()
            ->select('purpose', DB::raw('count(*) as calls'), DB::raw('coalesce(sum(cost_usd), 0) as cost'))
            ->groupBy('purpose')
            ->get()
            ->keyBy(fn (AiCall $row) => $row->purpose->value);

        $since = CarbonImmutable::now('UTC')->startOfDay()->subDays(self::DAYS - 1);
        $daily = DB::table('ai_calls')
            ->selectRaw("to_char(created_at at time zone 'UTC', 'YYYY-MM-DD') as day, purpose, count(*) as calls, coalesce(sum(cost_usd), 0) as cost")
            ->where('created_at', '>=', $since)
            ->groupBy('day', 'purpose')
            ->orderByDesc('day')
            ->get();

        $days = [];

        foreach ($daily as $row) {
            $day = (string) $row->day;
            $days[$day] ??= ['day' => $day, 'calls' => 0, 'cost' => 0.0, 'by_purpose' => array_fill_keys($purposes, 0.0)];
            $days[$day]['calls'] += (int) $row->calls;
            $days[$day]['cost'] = round($days[$day]['cost'] + (float) $row->cost, 6);
            $days[$day]['by_purpose'][(string) $row->purpose] = round((float) $row->cost, 6);
        }

        $questions = Message::query()
            ->where('role', MessageRole::Assistant)
            ->where('status', '!=', MessageStatus::Pending)
            ->whereNotNull('total_cost_usd');

        $questionCount = (clone $questions)->count();

        return [
            'totals' => [
                'calls' => (int) $byPurpose->sum(fn (AiCall $row) => (int) $row->getAttribute('calls')),
                'cost' => round((float) $byPurpose->sum(fn (AiCall $row) => (float) $row->getAttribute('cost')), 6),
            ],
            'by_purpose' => array_map(fn (string $purpose) => [
                'purpose' => $purpose,
                'calls' => (int) ($byPurpose->get($purpose)?->getAttribute('calls') ?? 0),
                'cost' => round((float) ($byPurpose->get($purpose)?->getAttribute('cost') ?? 0), 6),
            ], $purposes),
            'by_day' => array_values($days),
            'questions' => [
                'count' => $questionCount,
                'average_cost' => $questionCount === 0 ? null : round((float) (clone $questions)->avg('total_cost_usd'), 6),
            ],
            'today' => [
                'spent' => round($this->cap->spentToday(), 6),
                'cap' => $this->cap->cap(),
            ],
            'days' => self::DAYS,
        ];
    }
}
