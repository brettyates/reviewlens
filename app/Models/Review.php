<?php

namespace App\Models;

use App\Reviews\Data\NormalizedReview;
use Carbon\CarbonImmutable;
use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A normalized review. Provider-specific fields live in `metadata`.
 *
 * @property int $id
 * @property int $subject_id
 * @property string $external_id
 * @property int $rating
 * @property string|null $title
 * @property string $body
 * @property string|null $author_display
 * @property CarbonImmutable $published_at
 * @property string|null $language
 * @property array<string, mixed> $metadata
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Subject $subject
 */
#[Fillable(['subject_id', 'external_id', 'rating', 'title', 'body', 'author_display', 'published_at', 'language', 'metadata'])]
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory;

    protected $attributes = [
        'metadata' => '{}',
    ];

    /**
     * The one place a NormalizedReview becomes review columns (subject_id aside).
     *
     * @return array{external_id: string, rating: int, title: string|null, body: string, author_display: string|null, published_at: CarbonImmutable, language: string|null, metadata: array<string, mixed>}
     */
    public static function attributesFrom(NormalizedReview $review): array
    {
        return [
            'external_id' => $review->externalId,
            'rating' => $review->rating,
            'title' => $review->title,
            'body' => $review->body,
            'author_display' => $review->authorDisplay,
            'published_at' => $review->publishedAt,
            'language' => $review->language,
            'metadata' => $review->metadata,
        ];
    }

    /**
     * Whether the stored review already holds this content. Compares metadata by key, not
     * by order, since Postgres jsonb reorders keys.
     *
     * @param  array{external_id: string, rating: int, title: string|null, body: string, author_display: string|null, published_at: CarbonImmutable, language: string|null, metadata: array<string, mixed>}  $attributes
     */
    public function hasContent(array $attributes): bool
    {
        $stored = $this->metadata;
        $incoming = $attributes['metadata'];
        ksort($stored);
        ksort($incoming);

        return $this->rating === $attributes['rating']
            && $this->title === $attributes['title']
            && $this->body === $attributes['body']
            && $this->author_display === $attributes['author_display']
            && $this->language === $attributes['language']
            && $this->published_at->equalTo($attributes['published_at'])
            && $stored === $incoming;
    }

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
            'rating' => 'integer',
            'published_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
