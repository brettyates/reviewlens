<?php

namespace App\Summary;

use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The ingestion summary for one subject, built from normalized subjects, ingestions,
 * reviews and themes only.
 */
class SubjectSummary
{
    /** Longest date span bucketed by day, then by week; anything longer is by month. */
    public const DAY_SPAN_DAYS = 31;

    public const WEEK_SPAN_DAYS = 26 * 7;

    /**
     * @return array<string, mixed>
     */
    public function for(Subject $subject): array
    {
        $reviews = $subject->reviews();
        $reviewCount = $reviews->count();
        $first = $this->date($subject->reviews()->min('published_at'));
        $last = $this->date($subject->reviews()->max('published_at'));

        /** @var Ingestion|null $latest */
        $latest = $subject->ingestions()->latest('id')->first();
        /** @var Ingestion|null $latestSucceeded */
        $latestSucceeded = $subject->ingestions()->where('status', 'succeeded')->latest('id')->first();
        /** @var Ingestion|null $themed */
        $themed = $subject->ingestions()->whereNotNull('themes_status')->latest('id')->first();

        $themes = $subject->themes()->get();

        return [
            'coverage' => [
                'review_count' => $reviewCount,
                'first_review_at' => $first?->toIso8601String(),
                'last_review_at' => $last?->toIso8601String(),
                'rating_count' => $subject->rating_count,
                'reviews_duplicate' => $latestSucceeded?->reviews_duplicate,
                'pages_fetched' => $latestSucceeded?->pages_fetched,
                'ingested_at' => $latestSucceeded?->finished_at?->toIso8601String(),
            ],
            'distribution' => $this->distribution($subject),
            'trend' => $this->trend($subject, $first, $last),
            'themes_status' => $themed?->themes_status?->value,
            'themes_error' => $themed?->themes_error,
            'themes' => $themes->map(fn (Theme $theme) => [
                'id' => $theme->id,
                'kind' => $theme->kind->value,
                'label' => $theme->label,
                'summary' => $theme->summary,
                'review_count' => $theme->review_count,
                'review_ids' => $theme->review_ids,
            ])->values()->all(),
            'reviews' => $this->themeReviews($subject, array_values(array_unique($themes->flatMap(fn (Theme $theme) => $theme->review_ids)->all()))),
            'readiness' => Readiness::evaluate($reviewCount, $latest?->status, $themed?->themes_status)->toArray(),
        ];
    }

    /**
     * Picks the trend bucket from the span of review dates.
     *
     * @return 'day'|'week'|'month'
     */
    public static function bucketFor(?CarbonImmutable $first, ?CarbonImmutable $last): string
    {
        if ($first === null || $last === null) {
            return 'day';
        }

        $days = $first->diffInDays($last);

        return match (true) {
            $days <= self::DAY_SPAN_DAYS => 'day',
            $days <= self::WEEK_SPAN_DAYS => 'week',
            default => 'month',
        };
    }

    /**
     * Review counts per star rating, 1 to 5, zero-filled.
     *
     * @return list<array{rating: int, count: int}>
     */
    private function distribution(Subject $subject): array
    {
        /** @var array<int, int> $counts */
        $counts = $subject->reviews()
            ->selectRaw('rating, count(*) as aggregate')
            ->groupBy('rating')
            ->pluck('aggregate', 'rating')
            ->map(fn (mixed $count) => (int) $count)
            ->all();

        return array_map(fn (int $rating) => ['rating' => $rating, 'count' => $counts[$rating] ?? 0], range(1, 5));
    }

    /**
     * Average rating per day, week or month (UTC), for periods that have reviews.
     *
     * @return array{bucket: string, points: list<array{period: string, average: float, count: int}>}
     */
    private function trend(Subject $subject, ?CarbonImmutable $first, ?CarbonImmutable $last): array
    {
        $bucket = self::bucketFor($first, $last);

        $rows = DB::table('reviews')
            ->where('subject_id', $subject->id)
            ->selectRaw("date_trunc(?, published_at at time zone 'UTC') as period, avg(rating) as average, count(*) as aggregate", [$bucket])
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        return [
            'bucket' => $bucket,
            'points' => array_values($rows->map(fn (object $row) => [
                'period' => CarbonImmutable::parse((string) $row->period, 'UTC')->toDateString(),
                'average' => round((float) $row->average, 2),
                'count' => (int) $row->aggregate,
            ])->all()),
        ];
    }

    /**
     * The reviews the themes point at, keyed by ID.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function themeReviews(Subject $subject, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $subject->reviews()
            ->whereIn('id', $ids)
            ->orderByDesc('published_at')
            ->get(['id', 'rating', 'title', 'body', 'author_display', 'published_at', 'metadata'])
            ->mapWithKeys(fn (Review $review) => [$review->id => [
                'id' => $review->id,
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'author' => $review->author_display,
                'published_at' => $review->published_at->toIso8601String(),
                'version' => is_string($review->metadata['app_version'] ?? null) ? $review->metadata['app_version'] : null,
            ]])
            ->all();
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value)->utc();
    }
}
