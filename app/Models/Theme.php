<?php

namespace App\Models;

use App\Enums\ThemeKind;
use Carbon\CarbonImmutable;
use Database\Factories\ThemeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A praise or pain-point theme from a subject's current theme set.
 *
 * @property int $id
 * @property int $subject_id
 * @property int $ingestion_id
 * @property ThemeKind $kind
 * @property string $label
 * @property string $summary
 * @property int $review_count
 * @property list<int> $review_ids
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['subject_id', 'ingestion_id', 'kind', 'label', 'summary', 'review_count', 'review_ids', 'position'])]
class Theme extends Model
{
    /** @use HasFactory<ThemeFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ThemeKind::class,
            'review_count' => 'integer',
            'review_ids' => 'array',
            'position' => 'integer',
        ];
    }
}
