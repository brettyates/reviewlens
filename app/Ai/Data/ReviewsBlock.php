<?php

namespace App\Ai\Data;

use App\Models\Review;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The `<reviews>` block: the only place review text enters a prompt. Built from one
 * subject's normalized review rows; review text is XML-escaped so it can't close a tag.
 */
final class ReviewsBlock
{
    private ?string $text = null;

    /**
     * @param  Collection<int, Review>  $reviews
     */
    public function __construct(
        public readonly int $subjectId,
        public readonly int $ingestionId,
        private readonly Collection $reviews,
    ) {
        foreach ($reviews as $review) {
            if ($review->subject_id !== $subjectId) {
                throw new InvalidArgumentException("Review {$review->id} belongs to another subject.");
            }
        }
    }

    public function count(): int
    {
        return $this->reviews->count();
    }

    /**
     * @return list<int>
     */
    public function reviewIds(): array
    {
        return array_values($this->reviews->map(fn (Review $review): int => $review->id)->all());
    }

    public function text(): string
    {
        return $this->text ??= $this->render();
    }

    /**
     * What ai_calls stores instead of the block's text.
     *
     * @return array{reviews_ref: int, review_count: int, sha256: string}
     */
    public function reference(): array
    {
        return [
            'reviews_ref' => $this->ingestionId,
            'review_count' => $this->count(),
            'sha256' => hash('sha256', $this->text()),
        ];
    }

    private function render(): string
    {
        $lines = ['<reviews>'];

        foreach ($this->reviews as $review) {
            $attributes = [
                'id' => (string) $review->id,
                'rating' => (string) $review->rating,
                'date' => $review->published_at->utc()->toDateString(),
            ];

            $version = $review->metadata['app_version'] ?? null;

            if (is_string($version) && $version !== '') {
                $attributes['version'] = $version;
            }

            $tag = '<review';

            foreach ($attributes as $name => $value) {
                $tag .= ' '.$name.'="'.self::escape($value).'"';
            }

            $content = $review->title !== null && $review->title !== ''
                ? $review->title."\n".$review->body
                : $review->body;

            $lines[] = $tag.'>';
            $lines[] = self::escape($content);
            $lines[] = '</review>';
        }

        $lines[] = '</reviews>';

        return implode("\n", $lines);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
