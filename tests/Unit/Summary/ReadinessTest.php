<?php

use App\Enums\IngestionStatus;
use App\Enums\ThemesStatus;
use App\Summary\Readiness;

it('evaluates readiness', function (int $reviews, ?IngestionStatus $ingestion, ?ThemesStatus $themes, bool $ready, ?string $reason) {
    $readiness = Readiness::evaluate($reviews, $ingestion, $themes);

    expect($readiness->ready)->toBe($ready)
        ->and($readiness->reason)->toBe($reason)
        ->and($readiness->message)->not->toBe('');
})->with([
    'exactly 20 reviews, themes succeeded' => [20, IngestionStatus::Succeeded, ThemesStatus::Succeeded, true, null],
    'themes skipped (nothing changed)' => [500, IngestionStatus::Succeeded, ThemesStatus::Skipped, true, null],
    '19 reviews' => [19, IngestionStatus::Succeeded, ThemesStatus::Succeeded, false, 'too_few_reviews'],
    'zero reviews' => [0, IngestionStatus::Succeeded, ThemesStatus::Skipped, false, 'too_few_reviews'],
    'themes pending' => [100, IngestionStatus::Succeeded, ThemesStatus::Pending, false, 'themes_pending'],
    'themes running' => [100, IngestionStatus::Succeeded, ThemesStatus::Running, false, 'themes_pending'],
    'themes never started' => [100, IngestionStatus::Succeeded, null, false, 'themes_pending'],
    'themes failed' => [100, IngestionStatus::Succeeded, ThemesStatus::Failed, false, 'themes_failed'],
    'ingestion queued' => [100, IngestionStatus::Queued, ThemesStatus::Succeeded, false, 'ingestion_running'],
    'ingestion running' => [100, IngestionStatus::Running, ThemesStatus::Succeeded, false, 'ingestion_running'],
    'latest ingestion failed, earlier themes done' => [100, IngestionStatus::Failed, ThemesStatus::Succeeded, true, null],
    'no ingestion at all' => [0, null, null, false, 'too_few_reviews'],
]);

it('says "Ready for analysis" when ready, and counts reviews when too few', function () {
    expect(Readiness::evaluate(20, IngestionStatus::Succeeded, ThemesStatus::Succeeded)->message)->toBe('Ready for analysis')
        ->and(Readiness::evaluate(1, IngestionStatus::Succeeded, ThemesStatus::Succeeded)->message)->toContain('Only 1 review:')
        ->and(Readiness::evaluate(19, IngestionStatus::Succeeded, ThemesStatus::Succeeded)->message)->toContain('Only 19 reviews');
});
