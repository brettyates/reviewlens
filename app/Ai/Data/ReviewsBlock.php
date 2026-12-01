<?php

namespace App\Ai\Data;

use App\Models\Review;
use App\Models\Subject;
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
        public readonly ?int $total = null,
    ) {
        foreach ($reviews as $review) {
            if ($review->subject_id !== $subjectId) {
                throw new InvalidArgumentException("Review {$review->id} belongs to another subject.");
            }
        }
    }

    /**
     * The block every prompt uses: the subject's reviews newest first, each review's title
     * and body capped at `ai.review_max_chars`, stopping before the block passes
     * `ai.reviews_block_max_bytes` (75K estimated tokens at ~2.8 bytes per token). The
     * opening tag states how many reviews were included out of the total. The same rows
     * always give the same block, so the prompt cache key is stable.
     */
    public static function forSubject(Subject $subject, int $ingestionId): self
    {
        /** @var Collection<int, Review> $all */
        $all = $subject->reviews()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get(['id', 'subject_id', 'rating', 'title', 'body', 'published_at', 'metadata']);

        $maxBytes = (int) config('ai.reviews_block_max_bytes');
        $maxChars = (int) config('ai.review_max_chars');
        $total = $all->count();
        // The wrapper's own bytes, with room for the counts.
        $used = strlen(self::openingTag($total, $total)) + strlen("\n</reviews>");
        $kept = [];

        foreach ($all as $review) {
            [$title, $body] = self::capped($review->title, $review->body, $maxChars);
            $review->title = $title;
            $review->body = $body;

            $bytes = strlen(self::renderReview($review)) + 1;

            if ($used + $bytes > $maxBytes) {
                break;
            }

            $used += $bytes;
            $kept[] = $review;
        }

        return new self($subject->id, $ingestionId, collect($kept), $total);
    }

    /**
     * Caps title + body at $maxChars characters in all, marking the cut.
     *
     * @return array{0: string|null, 1: string}
     */
    private static function capped(?string $title, string $body, int $maxChars): array
    {
        $titleLength = $title === null ? 0 : mb_strlen($title);

        if ($titleLength + mb_strlen($body) <= $maxChars) {
            return [$title, $body];
        }

        if ($title !== null && $titleLength >= $maxChars) {
            return [mb_substr($title, 0, $maxChars).'…[truncated]', ''];
        }

        return [$title, mb_substr($body, 0, max(0, $maxChars - $titleLength)).'…[truncated]'];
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
        $lines = [$this->total === null ? '<reviews>' : self::openingTag($this->total, $this->count())];

        foreach ($this->reviews as $review) {
            $lines[] = self::renderReview($review);
        }

        $lines[] = '</reviews>';

        return implode("\n", $lines);
    }

    private static function openingTag(int $total, int $included): string
    {
        return "<reviews total=\"{$total}\" included=\"{$included}\">";
    }

    private static function renderReview(Review $review): string
    {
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

        return $tag.">\n".self::escape($content)."\n</review>";
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
