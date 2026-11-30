<?php

namespace App\Reviews\Providers\AppStore;

use App\Reviews\Contracts\ReviewNormalizer;
use App\Reviews\Data\NormalizedReview;
use App\Reviews\Data\SubjectRef;
use App\Reviews\Exceptions\UnnormalizableReview;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Maps one customer-reviews feed entry (every value under `label`) to a NormalizedReview.
 */
class AppStoreNormalizer implements ReviewNormalizer
{
    public function normalize(array $raw, SubjectRef $ref): NormalizedReview
    {
        $id = $this->label($raw, 'id');
        $rating = $this->label($raw, 'im:rating');
        $body = $this->label($raw, 'content');
        $updated = $this->label($raw, 'updated');

        if ($id === null || $id === '') {
            throw new UnnormalizableReview('App Store entry has no review ID.');
        }

        if ($rating === null || preg_match('/^[1-5]$/', $rating) !== 1) {
            throw new UnnormalizableReview("App Store review {$id} has no 1–5 rating.");
        }

        if ($body === null || trim($body) === '') {
            throw new UnnormalizableReview("App Store review {$id} has no text.");
        }

        try {
            $publishedAt = $updated === null || $updated === '' ? null : CarbonImmutable::parse($updated);
        } catch (Throwable) {
            $publishedAt = null;
        }

        if ($publishedAt === null) {
            throw new UnnormalizableReview("App Store review {$id} has no valid date.");
        }

        $title = $this->label($raw, 'title');
        $author = is_array($raw['author'] ?? null) ? $this->label($raw['author'], 'name') : null;
        $version = $this->label($raw, 'im:version');

        return new NormalizedReview(
            provider: AppStoreProvider::KEY,
            externalId: $id,
            rating: (int) $rating,
            title: $title === null || trim($title) === '' ? null : $title,
            body: $body,
            authorDisplay: $author === null || trim($author) === '' ? null : $author,
            publishedAt: $publishedAt,
            language: null,
            metadata: [
                'app_version' => $version === null || $version === '' ? null : $version,
                'vote_sum' => (int) ($this->label($raw, 'im:voteSum') ?? 0),
                'vote_count' => (int) ($this->label($raw, 'im:voteCount') ?? 0),
            ],
        );
    }

    /**
     * @param  array<array-key, mixed>  $node
     */
    private function label(array $node, string $key): ?string
    {
        $value = $node[$key] ?? null;
        $label = is_array($value) ? ($value['label'] ?? null) : null;

        return is_scalar($label) ? (string) $label : null;
    }
}
