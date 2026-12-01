<?php

namespace App\Chat;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Message;

/**
 * The turns sent with a question: completed question/answer pairs before it (assistant turns
 * as the text the user saw), newest last, capped at a number of messages.
 */
final class ConversationHistory
{
    /**
     * @return array{question: string, history: list<array{role: 'user'|'assistant', content: string}>}
     */
    public static function for(Message $pending, int $limit): array
    {
        $messages = Message::query()
            ->where('conversation_id', $pending->conversation_id)
            ->where('id', '<', $pending->id)
            ->orderBy('id')
            ->get(['id', 'role', 'status', 'content']);

        $question = $messages->last(fn (Message $message) => $message->role === MessageRole::User);
        $before = $question === null ? collect() : $messages->filter(fn (Message $message) => $message->id < $question->id)->values();

        $pairs = [];

        foreach ($before as $index => $message) {
            $next = $before->get($index + 1);

            if ($message->role === MessageRole::User
                && $next instanceof Message
                && $next->role === MessageRole::Assistant
                && $next->status === MessageStatus::Done
                && $next->content !== '') {
                $pairs[] = ['role' => 'user', 'content' => $message->content];
                $pairs[] = ['role' => 'assistant', 'content' => $next->content];
            }
        }

        $keep = max(0, $limit - $limit % 2);

        return [
            'question' => $question === null ? '' : $question->content,
            'history' => $keep === 0 ? [] : array_slice($pairs, -$keep),
        ];
    }
}
