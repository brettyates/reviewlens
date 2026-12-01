<?php

namespace App\Http\Presenters;

use App\Models\Ingestion;
use App\Models\Subject;
use App\Reviews\Data\SubjectRef;
use App\Reviews\ProviderRegistry;

/**
 * The props shape of a subject and an ingestion (resources/js/types/models.ts).
 */
class SubjectPresenter
{
    /**
     * Saved subjects site-wide, newest first: the History list.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(int $limit = 50): array
    {
        return array_values(Subject::query()
            ->withCount('reviews')
            ->with('latestIngestion')
            ->latest('updated_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Subject $subject) => self::present($subject))
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(Subject $subject): array
    {
        /** @var array<string, string> $storefronts */
        $storefronts = config('reviews.app_store.storefronts');
        /** @var Ingestion|null $latest */
        $latest = $subject->relationLoaded('latestIngestion') ? $subject->latestIngestion : null;

        return [
            'id' => $subject->id,
            'provider' => $subject->provider,
            'external_id' => $subject->external_id,
            'kind' => $subject->kind->value,
            'name' => $subject->name,
            'icon_url' => $subject->icon_url,
            'locale' => $subject->locale,
            'locale_name' => $storefronts[$subject->locale] ?? strtoupper($subject->locale),
            'store_url' => app(ProviderRegistry::class)
                ->get($subject->provider)
                ->subjectUrl(new SubjectRef($subject->provider, $subject->external_id, $subject->locale)),
            'average_rating' => $subject->average_rating,
            'rating_count' => $subject->rating_count,
            'developer' => is_string($subject->metadata['developer'] ?? null) ? $subject->metadata['developer'] : null,
            'review_count' => (int) ($subject->getAttribute('reviews_count') ?? $subject->reviews()->count()),
            'last_ingested_at' => $subject->last_ingested_at?->toIso8601String(),
            'latest_ingestion_id' => $latest?->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function ingestion(Ingestion $ingestion): array
    {
        return [
            'id' => $ingestion->id,
            'status' => $ingestion->status->value,
            'pages_fetched' => $ingestion->pages_fetched,
            // The provider's page cap, for a determinate progress bar.
            'max_pages' => app(ProviderRegistry::class)->get($ingestion->subject->provider)->maxPages(),
            'reviews_seen' => $ingestion->reviews_seen,
            'reviews_new' => $ingestion->reviews_new,
            'reviews_duplicate' => $ingestion->reviews_duplicate,
            'reviews_updated' => $ingestion->reviews_updated,
            'error' => $ingestion->error,
            'themes_status' => $ingestion->themes_status?->value,
            'started_at' => $ingestion->started_at?->toIso8601String(),
            'finished_at' => $ingestion->finished_at?->toIso8601String(),
            'created_at' => $ingestion->created_at?->toIso8601String(),
        ];
    }
}
