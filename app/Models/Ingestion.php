<?php

namespace App\Models;

use App\Enums\IngestionStatus;
use App\Enums\ThemesStatus;
use Carbon\CarbonImmutable;
use Database\Factories\IngestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of fetching a subject's reviews.
 *
 * @property int $id
 * @property int $subject_id
 * @property IngestionStatus $status
 * @property int $pages_fetched
 * @property int $reviews_seen
 * @property int $reviews_new
 * @property int $reviews_duplicate
 * @property int $reviews_updated
 * @property string|null $error
 * @property ThemesStatus|null $themes_status
 * @property string|null $themes_error
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Subject $subject
 */
#[Fillable(['subject_id', 'status', 'pages_fetched', 'reviews_seen', 'reviews_new', 'reviews_duplicate', 'reviews_updated', 'error', 'themes_status', 'themes_error', 'started_at', 'finished_at'])]
class Ingestion extends Model
{
    /** @use HasFactory<IngestionFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'queued',
        'pages_fetched' => 0,
        'reviews_seen' => 0,
        'reviews_new' => 0,
        'reviews_duplicate' => 0,
        'reviews_updated' => 0,
    ];

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @param  Builder<Ingestion>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', [IngestionStatus::Queued, IngestionStatus::Running]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => IngestionStatus::class,
            'pages_fetched' => 'integer',
            'reviews_seen' => 'integer',
            'reviews_new' => 'integer',
            'reviews_duplicate' => 'integer',
            'reviews_updated' => 'integer',
            'themes_status' => ThemesStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
