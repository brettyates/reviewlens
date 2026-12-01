<?php

namespace App\Jobs;

use App\Enums\IngestionStatus;
use App\Enums\ThemesStatus;
use App\Models\Ingestion;
use App\Models\Review;
use App\Reviews\Contracts\ReviewNormalizer;
use App\Reviews\Data\NormalizedReview;
use App\Reviews\Data\SubjectRef;
use App\Reviews\Exceptions\ProviderUnavailable;
use App\Reviews\Exceptions\UnnormalizableReview;
use App\Reviews\ProviderRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fetches a subject's reviews page by page from its provider and stores them normalized.
 * Provider-agnostic: it only sees RawPage entries and NormalizedReview.
 */
class IngestReviews implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // Up to 10 pages spaced by AppStoreGate (2 s each by default) while other ingestions
    // share the gate; still under DB_QUEUE_RETRY_AFTER (660).
    public int $timeout = 300;

    public function __construct(public Ingestion $ingestion) {}

    public function handle(ProviderRegistry $registry): void
    {
        $ingestion = $this->ingestion;
        $subject = $ingestion->subject;
        $provider = $registry->get($subject->provider);
        $ref = new SubjectRef($subject->provider, $subject->external_id, $subject->locale);
        $delayMs = (int) config("reviews.{$provider->key()}.page_delay_ms", 0);

        $ingestion->forceFill([
            'status' => IngestionStatus::Running,
            'started_at' => now(),
            'finished_at' => null,
            'error' => null,
        ])->save();

        try {
            for ($page = 1; $page <= $provider->maxPages(); $page++) {
                if ($page > 1 && $delayMs > 0) {
                    Sleep::for($delayMs)->milliseconds();
                }

                // Counted before the request, so a failed page is counted too.
                $ingestion->pages_fetched++;
                $ingestion->save();

                $raw = $provider->fetchPage($ref, $page);
                $this->store($ingestion, $provider->normalizer(), $raw->entries, $ref);

                if ($raw->isEmpty() || $raw->isLast) {
                    break;
                }
            }
        } catch (ProviderUnavailable $e) {
            $this->fail($ingestion, $e->getMessage());

            return;
        }

        $ingestion->forceFill([
            'status' => IngestionStatus::Succeeded,
            'finished_at' => now(),
            'themes_status' => ThemesStatus::Pending,
        ])->save();
        $subject->forceFill(['last_ingested_at' => now()])->save();

        ExtractThemes::dispatch($ingestion);
    }

    /**
     * Covers what handle() doesn't catch, including the worker's timeout.
     */
    public function failed(?Throwable $exception): void
    {
        $ingestion = $this->ingestion->fresh();

        if ($ingestion === null || $ingestion->status->isFinished()) {
            return;
        }

        $this->fail($ingestion, 'The ingestion stopped unexpectedly. Try refreshing.');
    }

    /**
     * Inserts new reviews and updates changed ones, then saves the page's counts.
     *
     * @param  list<array<string, mixed>>  $entries
     */
    private function store(Ingestion $ingestion, ReviewNormalizer $normalizer, array $entries, SubjectRef $ref): void
    {
        /** @var array<string, NormalizedReview> $reviews */
        $reviews = [];
        $repeats = 0;

        foreach ($entries as $entry) {
            try {
                $review = $normalizer->normalize($entry, $ref);
            } catch (UnnormalizableReview $e) {
                Log::warning('Skipped a review that could not be normalized.', [
                    'ingestion_id' => $ingestion->id,
                    'provider' => $ref->provider,
                    'reason' => $e->getMessage(),
                ]);

                continue;
            }

            if (isset($reviews[$review->externalId])) {
                $repeats++;
            }

            $reviews[$review->externalId] = $review;
        }

        DB::transaction(function () use ($ingestion, $reviews, $repeats) {
            $existing = Review::query()
                ->where('subject_id', $ingestion->subject_id)
                ->whereIn('external_id', array_map('strval', array_keys($reviews)))
                ->get()
                ->keyBy('external_id');

            foreach ($reviews as $externalId => $review) {
                $attributes = Review::attributesFrom($review);
                $current = $existing->get((string) $externalId);

                if ($current === null) {
                    Review::create(['subject_id' => $ingestion->subject_id, ...$attributes]);
                    $ingestion->reviews_new++;

                    continue;
                }

                $ingestion->reviews_duplicate++;

                if (! $current->hasContent($attributes)) {
                    $current->update($attributes);
                    $ingestion->reviews_updated++;
                }
            }

            $ingestion->reviews_seen += count($reviews) + $repeats;
            $ingestion->reviews_duplicate += $repeats;
            $ingestion->save();
        });
    }

    private function fail(Ingestion $ingestion, string $error): void
    {
        $ingestion->forceFill([
            'status' => IngestionStatus::Failed,
            'error' => Str::limit($error, 500),
            'finished_at' => now(),
        ])->save();
    }
}
