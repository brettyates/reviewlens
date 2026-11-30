<?php

namespace App\Reviews;

use App\Enums\IngestionStatus;
use App\Jobs\IngestReviews;
use App\Models\Ingestion;
use App\Models\Subject;

/**
 * Queues an ingestion for a subject, or returns the one already queued or running.
 */
class StartIngestion
{
    public function __invoke(Subject $subject): Ingestion
    {
        $active = $subject->ingestions()->active()->latest('id')->first();

        if ($active !== null) {
            return $active;
        }

        $ingestion = $subject->ingestions()->create(['status' => IngestionStatus::Queued]);

        IngestReviews::dispatch($ingestion);

        return $ingestion;
    }
}
