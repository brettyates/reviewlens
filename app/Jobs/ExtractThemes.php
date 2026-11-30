<?php

namespace App\Jobs;

use App\Ai\ThemeExtractor;
use App\Enums\ThemesStatus;
use App\Models\Ingestion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs theme extraction after a successful ingestion or refresh.
 */
class ExtractThemes implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // Below the database queue's retry_after (config/queue.php), and above the SDK's
    // timeout and retries for one long Opus call.
    public int $timeout = 600;

    public function __construct(public Ingestion $ingestion) {}

    public function handle(ThemeExtractor $extractor): void
    {
        $ingestion = $this->ingestion;

        if ($extractor->shouldSkip($ingestion)) {
            $ingestion->forceFill(['themes_status' => ThemesStatus::Skipped, 'themes_error' => null])->save();

            return;
        }

        $extractor->extract($ingestion);
    }

    /**
     * Covers what handle() doesn't catch, including the worker's timeout.
     */
    public function failed(?Throwable $exception): void
    {
        $ingestion = $this->ingestion->fresh();

        if ($ingestion === null || ! ($ingestion->themes_status?->isActive() ?? false)) {
            return;
        }

        $ingestion->forceFill([
            'themes_status' => ThemesStatus::Failed,
            'themes_error' => 'Theme extraction stopped unexpectedly. Try refreshing.',
        ])->save();
    }
}
