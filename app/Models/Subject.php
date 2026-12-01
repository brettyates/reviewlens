<?php

namespace App\Models;

use App\Enums\SubjectKind;
use App\Reviews\Data\SubjectDetails;
use Carbon\CarbonImmutable;
use Database\Factories\SubjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The thing being reviewed: an app today; later a product, place or business.
 *
 * @property int $id
 * @property string $provider
 * @property string $external_id
 * @property string $locale
 * @property SubjectKind $kind
 * @property string $name
 * @property string|null $icon_url
 * @property float|null $average_rating
 * @property int|null $rating_count
 * @property array<string, mixed> $metadata
 * @property CarbonImmutable|null $last_ingested_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['provider', 'external_id', 'locale', 'kind', 'name', 'icon_url', 'average_rating', 'rating_count', 'metadata', 'last_ingested_at'])]
class Subject extends Model
{
    /** @use HasFactory<SubjectFactory> */
    use HasFactory;

    protected $attributes = [
        'metadata' => '{}',
    ];

    /**
     * The columns a provider's SubjectDetails fill in.
     *
     * @return array<string, mixed>
     */
    public static function attributesFrom(SubjectDetails $details): array
    {
        return [
            'kind' => $details->kind,
            'name' => $details->name,
            'icon_url' => $details->iconUrl,
            'average_rating' => $details->averageRating,
            'rating_count' => $details->ratingCount,
            'metadata' => $details->metadata,
        ];
    }

    /**
     * @return HasMany<Ingestion, $this>
     */
    public function ingestions(): HasMany
    {
        return $this->hasMany(Ingestion::class);
    }

    /**
     * @return HasOne<Ingestion, $this>
     */
    public function latestIngestion(): HasOne
    {
        return $this->hasOne(Ingestion::class)->latestOfMany();
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * The current theme set, in display order.
     *
     * @return HasMany<Theme, $this>
     */
    public function themes(): HasMany
    {
        return $this->hasMany(Theme::class)->orderBy('position');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SubjectKind::class,
            'average_rating' => 'float',
            'rating_count' => 'integer',
            'metadata' => 'array',
            'last_ingested_at' => 'datetime',
        ];
    }
}
