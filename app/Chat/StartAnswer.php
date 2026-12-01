<?php

namespace App\Chat;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\AnswerQuestion;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Stores a question and its pending answer, then queues the answer job after commit.
 */
final class StartAnswer
{
    public static function for(Conversation $conversation, string $question): Message
    {
        $pending = DB::transaction(function () use ($conversation, $question): Message {
            Message::create([
                'conversation_id' => $conversation->id,
                'role' => MessageRole::User,
                'status' => MessageStatus::Done,
                'content' => $question,
            ]);

            $conversation->touch();

            return Message::create([
                'conversation_id' => $conversation->id,
                'role' => MessageRole::Assistant,
                'status' => MessageStatus::Pending,
                'content' => '',
            ]);
        });

        AnswerQuestion::dispatch($pending);

        return $pending;
    }
}
