<?php

namespace App\Jobs;

use App\Chat\AskQuestion;
use App\Chat\GuardDecision;
use App\Enums\MessageStatus;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Answers a pending assistant message. Runs on the `chat` queue, which the worker serves
 * before `default`, so answers don't wait behind ingestion or theme jobs.
 */
class AnswerQuestion implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // Below the database queue's retry_after; above the parallel calls' own timeout.
    public int $timeout = 600;

    public function __construct(public Message $message)
    {
        $this->onQueue('chat');
    }

    public function handle(AskQuestion $ask): void
    {
        $ask->handle($this->message);
    }

    /**
     * Covers what handle() doesn't catch, including the worker's timeout.
     */
    public function failed(?Throwable $exception): void
    {
        $message = $this->message->fresh();

        if ($message === null || $message->status !== MessageStatus::Pending) {
            return;
        }

        $message->forceFill([
            'status' => MessageStatus::Failed,
            'content' => GuardDecision::FAILURE_TEXT,
            'error' => GuardDecision::FAILURE_TEXT,
        ])->save();
    }
}
