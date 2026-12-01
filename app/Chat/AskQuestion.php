<?php

namespace App\Chat;

use App\Ai\DailySpendCap;
use App\Ai\Data\ReviewsBlock;
use App\Ai\Prompt;
use App\Ai\ReviewAnalyst;
use App\Ai\ScopeClassifier;
use App\Chat\Data\AnalystVerdict;
use App\Chat\Data\Decision;
use App\Chat\Data\ScopeVerdict;
use App\Enums\AiPurpose;
use App\Enums\MessageOutcome;
use App\Enums\MessageStatus;
use App\Models\AiCall;
use App\Models\Message;
use App\Models\Subject;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Answers one pending assistant message: runs the answer call and the Haiku scope check in
 * parallel, decides what to show (GuardDecision), checks citations and stores the result.
 */
class AskQuestion
{
    public function __construct(
        private readonly ReviewAnalyst $analyst,
        private readonly ScopeClassifier $classifier,
        private readonly DailySpendCap $cap,
    ) {}

    /**
     * @param  bool  $eval  log both calls with purpose `eval`
     */
    public function handle(Message $pending, bool $eval = false): Message
    {
        if ($pending->status !== MessageStatus::Pending) {
            return $pending;
        }

        $subject = $pending->conversation->subject;

        if ($this->cap->reached()) {
            $this->cap->logRefusal($eval ? AiPurpose::Eval : AiPurpose::Answer, $subject->id);

            return $this->fail($pending, DailySpendCap::MESSAGE);
        }

        $block = $this->block($subject);
        $id = $pending->id;

        try {
            // Each closure runs in its own process and captures only scalars; it resolves its
            // service from the container there. Neither throws across the boundary.
            $results = Concurrency::run([
                'answer' => static fn () => app(AskQuestion::class)->runAnswer($id, $eval),
                'scope' => static fn () => app(AskQuestion::class)->runScope($id, $eval),
            ], (int) config('ai.parallel_timeout'));

            $analyst = $results['answer'] instanceof AnalystVerdict ? $results['answer'] : AnalystVerdict::failed('No answer verdict.');
            $scope = $results['scope'] instanceof ScopeVerdict ? $results['scope'] : ScopeVerdict::failed('No scope verdict.');
        } catch (Throwable $e) {
            Log::error('The parallel guard calls failed.', ['message_id' => $id, 'error' => Str::limit($e->getMessage(), 300)]);
            $analyst = AnalystVerdict::failed('Parallel run failed.');
            $scope = ScopeVerdict::failed('Parallel run failed.');
        }

        $decision = GuardDecision::decide($analyst, $scope, $subject->name, Prompt::providerName($subject));

        return $this->store($pending, $decision, $block, $analyst);
    }

    /**
     * The answer call, run inside a child process.
     */
    public function runAnswer(int $messageId, bool $eval = false): AnalystVerdict
    {
        try {
            $pending = Message::with('conversation.subject')->findOrFail($messageId);
            $subject = $pending->conversation->subject;
            $context = ConversationHistory::for($pending, (int) config('ai.answer.history_turns'));

            return $this->analyst->answer(
                $subject,
                $this->block($subject),
                $context['history'],
                $context['question'],
                $eval ? AiPurpose::Eval : AiPurpose::Answer,
                $pending->conversation_id,
                $pending->id,
            );
        } catch (Throwable $e) {
            return AnalystVerdict::failed(Str::limit(class_basename($e).': '.$e->getMessage(), 300));
        }
    }

    /**
     * The Haiku scope check, run inside a child process.
     */
    public function runScope(int $messageId, bool $eval = false): ScopeVerdict
    {
        try {
            $pending = Message::with('conversation.subject')->findOrFail($messageId);
            $subject = $pending->conversation->subject;
            $context = ConversationHistory::for($pending, (int) config('ai.answer.history_turns'));

            return $this->classifier->check(
                $subject,
                $context['history'],
                $context['question'],
                $eval ? AiPurpose::Eval : AiPurpose::ScopeCheck,
                $pending->conversation_id,
                $pending->id,
                $subject->latestIngestion()->value('id'),
            );
        } catch (Throwable $e) {
            return ScopeVerdict::failed(Str::limit(class_basename($e).': '.$e->getMessage(), 300));
        }
    }

    private function block(Subject $subject): ReviewsBlock
    {
        return ReviewsBlock::forSubject($subject, (int) $subject->latestIngestion()->value('id'));
    }

    private function store(Message $pending, Decision $decision, ReviewsBlock $block, AnalystVerdict $analyst): Message
    {
        $attributes = match ($decision->show) {
            Decision::ANSWER => (function () use ($decision, $block, $analyst): array {
                $filtered = CitationFilter::apply($decision->text, $analyst->citedReviewIds, $block->reviewIds());

                return [
                    'status' => MessageStatus::Done,
                    'outcome' => MessageOutcome::Answered,
                    'content' => $filtered['text'],
                    'cited_review_ids' => $filtered['ids'],
                    'decline_category' => null,
                ];
            })(),
            Decision::DECLINE => [
                'status' => MessageStatus::Done,
                'outcome' => MessageOutcome::Declined,
                // A decline never cites reviews; strip any markers the wording carried.
                'content' => trim((string) preg_replace('/\s?\[R\d+(?:\s*,\s*R\d+)*\]/', '', $decision->text)),
                'cited_review_ids' => [],
                'decline_category' => $decision->category,
            ],
            default => [
                'status' => MessageStatus::Failed,
                'outcome' => null,
                'content' => $decision->text,
                'error' => $decision->text,
                'cited_review_ids' => [],
                'decline_category' => null,
            ],
        };

        $pending->forceFill([...$attributes, 'guard' => $decision->guard])->save();

        return $this->total($pending);
    }

    private function fail(Message $pending, string $text): Message
    {
        $pending->forceFill([
            'status' => MessageStatus::Failed,
            'content' => $text,
            'error' => $text,
        ])->save();

        return $this->total($pending);
    }

    /**
     * The message's cost: the sum of its ai_calls rows, failed and refused ones included.
     */
    private function total(Message $message): Message
    {
        $sum = AiCall::query()->where('message_id', $message->id)->sum('cost_usd');
        $message->forceFill(['total_cost_usd' => round((float) $sum, 6)])->save();

        return $message;
    }
}
