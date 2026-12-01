<?php

namespace App\Http\Presenters;

use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Review;

/**
 * The `conversation` prop (resources/js/types/models.ts): its messages and the reviews they
 * cite. Never the guard internals or costs.
 */
class ConversationPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(Conversation $conversation): array
    {
        /** @var list<Message> $messages */
        $messages = $conversation->messages()->get()->all();
        /** @var list<int> $cited */
        $cited = collect($messages)->flatMap(fn (Message $message) => $message->cited_review_ids)->unique()->values()->all();

        return [
            'uuid' => $conversation->uuid,
            'created_at' => $conversation->created_at?->toIso8601String(),
            'pending' => collect($messages)->contains(fn (Message $message) => $message->status === MessageStatus::Pending),
            'messages' => array_map(fn (Message $message) => [
                'id' => $message->id,
                'role' => $message->role->value,
                'status' => $message->status->value,
                'content' => $message->content,
                'outcome' => $message->outcome?->value,
                'decline_category' => $message->decline_category?->value,
                'decline_label' => $message->decline_category?->label(),
                'cited_review_ids' => $message->cited_review_ids,
                'created_at' => $message->created_at?->toIso8601String(),
            ], $messages),
            'reviews' => self::reviews($conversation->subject_id, $cited),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private static function reviews(int $subjectId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Review::query()
            ->where('subject_id', $subjectId)
            ->whereIn('id', $ids)
            ->get(['id', 'rating', 'title', 'body', 'author_display', 'published_at', 'metadata'])
            ->mapWithKeys(fn (Review $review) => [$review->id => [
                'id' => $review->id,
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'author' => $review->author_display,
                'published_at' => $review->published_at->toIso8601String(),
                'version' => is_string($review->metadata['app_version'] ?? null) ? $review->metadata['app_version'] : null,
            ]])
            ->all();
    }
}
