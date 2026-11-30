<?php

namespace App\Ai;

use App\Ai\Contracts\AiClient;
use App\Ai\Data\AiRequest;
use App\Ai\Data\ReviewsBlock;
use App\Ai\Exceptions\AiCallFailed;
use App\Enums\AiPurpose;
use App\Enums\ThemeKind;
use App\Enums\ThemesStatus;
use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;
use App\Models\Theme;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Finds a subject's praise and pain-point themes with one Claude call over its normalized
 * reviews. A successful extraction replaces the subject's theme set; a failed or refused
 * one leaves the old set in place.
 */
class ThemeExtractor
{
    public const PROMPT_FILE = 'themes.md';

    public const MAX_PER_KIND = 6;

    public const LABEL_LIMIT = 60;

    public function __construct(private readonly AiClient $ai) {}

    /**
     * A refresh that found no new or changed reviews keeps the themes the subject has.
     */
    public function shouldSkip(Ingestion $ingestion): bool
    {
        return $ingestion->reviews_new + $ingestion->reviews_updated === 0
            && $ingestion->subject->themes()->exists();
    }

    public function extract(Ingestion $ingestion): ThemesStatus
    {
        $subject = $ingestion->subject;

        /** @var Collection<int, Review> $reviews */
        $reviews = $subject->reviews()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get(['id', 'subject_id', 'rating', 'title', 'body', 'published_at', 'metadata']);

        if ($reviews->isEmpty()) {
            return $this->finish($ingestion, ThemesStatus::Skipped);
        }

        $ingestion->forceFill(['themes_status' => ThemesStatus::Running, 'themes_error' => null])->save();

        $block = new ReviewsBlock($subject->id, $ingestion->id, $reviews);

        try {
            $result = $this->ai->send($this->request($subject, $ingestion, $block));
        } catch (AiCallFailed $e) {
            return $this->finish($ingestion, ThemesStatus::Failed, $e->getMessage());
        }

        if ($result->refused()) {
            $category = $result->stopDetails['category'] ?? null;

            return $this->finish($ingestion, ThemesStatus::Failed, 'Claude declined to extract themes'.(is_string($category) ? " ({$category})." : '.'));
        }

        $themes = $this->clean($result->data['themes'] ?? null, $block->reviewIds());

        if ($themes === []) {
            return $this->finish($ingestion, ThemesStatus::Failed, 'Claude returned no usable themes.');
        }

        DB::transaction(function () use ($subject, $ingestion, $themes) {
            $subject->themes()->delete();

            foreach ($themes as $position => $theme) {
                Theme::create([
                    'subject_id' => $subject->id,
                    'ingestion_id' => $ingestion->id,
                    ...$theme,
                    'review_count' => count($theme['review_ids']),
                    'position' => $position,
                ]);
            }

            $this->finish($ingestion, ThemesStatus::Succeeded);
        });

        return ThemesStatus::Succeeded;
    }

    public function request(Subject $subject, Ingestion $ingestion, ReviewsBlock $block): AiRequest
    {
        [$template, $version] = self::prompt();

        /** @var array<string, string> $storefronts */
        $storefronts = config('reviews.app_store.storefronts');

        $system = strtr($template, [
            '{kind}' => $subject->kind->value,
            '{subject_name}' => $subject->name,
            '{provider_name}' => $subject->provider === 'app_store' ? 'Apple App Store' : $subject->provider,
            '{locale_name}' => $storefronts[$subject->locale] ?? strtoupper($subject->locale),
        ]);

        return new AiRequest(
            purpose: AiPurpose::Themes,
            model: (string) config('ai.models.themes'),
            promptVersion: $version,
            systemPrompt: $system,
            messages: [[
                'role' => 'user',
                'content' => "Extract the praise and pain-point themes from the {$block->count()} reviews in the <reviews> block.",
            ]],
            maxTokens: (int) config('ai.themes.max_tokens'),
            effort: (string) config('ai.themes.effort'),
            reviews: $block,
            cacheReviews: false,
            jsonSchema: self::schema(),
            subjectId: $subject->id,
            ingestionId: $ingestion->id,
        );
    }

    /**
     * The prompt template and its version: file name plus the first 12 hex of its sha256.
     *
     * @return array{0: string, 1: string}
     */
    public static function prompt(): array
    {
        $contents = file_get_contents(resource_path('prompts/'.self::PROMPT_FILE));

        if ($contents === false) {
            throw new RuntimeException('Missing prompt '.self::PROMPT_FILE);
        }

        return [$contents, self::PROMPT_FILE.'@'.substr(hash('sha256', $contents), 0, 12)];
    }

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['themes'],
            'properties' => [
                'themes' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['kind', 'label', 'summary', 'review_ids'],
                        'properties' => [
                            'kind' => ['type' => 'string', 'enum' => ['praise', 'pain_point']],
                            'label' => ['type' => 'string'],
                            'summary' => ['type' => 'string'],
                            'review_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Keeps well-formed themes, only with IDs of this subject's reviews (deduplicated), drops
     * themes left with none, and caps each kind.
     *
     * @param  list<int>  $validIds
     * @return list<array{kind: ThemeKind, label: string, summary: string, review_ids: list<int>}>
     */
    private function clean(mixed $themes, array $validIds): array
    {
        if (! is_array($themes)) {
            return [];
        }

        $valid = array_flip($validIds);
        $kept = [];
        $perKind = [];

        foreach ($themes as $theme) {
            if (! is_array($theme)) {
                continue;
            }

            $kind = ThemeKind::tryFrom(is_string($theme['kind'] ?? null) ? $theme['kind'] : '');
            $label = is_string($theme['label'] ?? null) ? trim($theme['label']) : '';
            $summary = is_string($theme['summary'] ?? null) ? trim($theme['summary']) : '';
            $ids = is_array($theme['review_ids'] ?? null) ? $theme['review_ids'] : [];

            if ($kind === null || $label === '' || ($perKind[$kind->value] ?? 0) >= self::MAX_PER_KIND) {
                continue;
            }

            $reviewIds = [];

            foreach ($ids as $id) {
                if (is_int($id) && isset($valid[$id])) {
                    $reviewIds[$id] = $id;
                }
            }

            if ($reviewIds === []) {
                continue;
            }

            $perKind[$kind->value] = ($perKind[$kind->value] ?? 0) + 1;
            $kept[] = [
                'kind' => $kind,
                'label' => Str::limit($label, self::LABEL_LIMIT),
                'summary' => Str::limit($summary, 500),
                'review_ids' => array_values($reviewIds),
            ];
        }

        return $kept;
    }

    private function finish(Ingestion $ingestion, ThemesStatus $status, ?string $error = null): ThemesStatus
    {
        $ingestion->forceFill([
            'themes_status' => $status,
            'themes_error' => $error === null ? null : Str::limit($error, 500),
        ])->save();

        return $status;
    }
}
