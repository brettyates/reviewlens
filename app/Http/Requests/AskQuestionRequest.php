<?php

namespace App\Http\Requests;

use App\Ai\DailySpendCap;
use App\Enums\AiPurpose;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Ingestion;
use App\Models\Subject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A question about a subject's reviews: at most `ai.question_max_chars` characters, asked
 * only when the subject has reviews, no ingestion is running, the conversation has no answer
 * pending, and the day's AI spend is under the cap.
 */
class AskQuestionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:'.(int) config('ai.question_max_chars')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'question.required' => 'Type a question about these reviews.',
            'question.max' => 'Keep questions to :max characters.',
        ];
    }

    public function question(): string
    {
        return trim((string) $this->validated('question'));
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $subject = $this->route('subject');
            $conversation = $this->route('conversation');

            if (! $subject instanceof Subject) {
                return;
            }

            if (! $subject->reviews()->exists()) {
                $validator->errors()->add('question', 'There are no reviews to ask about yet.');

                return;
            }

            if (Ingestion::query()->where('subject_id', $subject->id)->active()->exists()) {
                $validator->errors()->add('question', 'Reviews are still being ingested. Ask again when they’re ready.');

                return;
            }

            if ($conversation instanceof Conversation
                && $conversation->messages()->where('status', MessageStatus::Pending)->exists()) {
                $validator->errors()->add('question', 'Wait for the current answer before asking again.');

                return;
            }

            $cap = app(DailySpendCap::class);

            if ($cap->reached()) {
                $cap->logRefusal(AiPurpose::Answer, $subject->id);
                $validator->errors()->add('question', DailySpendCap::MESSAGE);
            }
        }];
    }
}
