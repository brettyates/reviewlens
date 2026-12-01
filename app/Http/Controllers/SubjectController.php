<?php

namespace App\Http\Controllers;

use App\Http\Presenters\ConversationPresenter;
use App\Http\Presenters\SubjectPresenter;
use App\Models\Conversation;
use App\Models\Ingestion;
use App\Models\Subject;
use App\Summary\SubjectSummary;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    /**
     * The workbench. Its `summary` prop is the summary endpoint; the page polls it
     * (partial reload) while themes are pending.
     */
    public function show(Subject $subject, SubjectSummary $summary): Response
    {
        return $this->render($subject, $summary, null);
    }

    /**
     * The workbench with a conversation open: its shareable URL. The page polls the
     * `conversation` prop while an answer is pending.
     */
    public function conversation(Subject $subject, Conversation $conversation, SubjectSummary $summary): Response
    {
        return $this->render($subject, $summary, $conversation);
    }

    private function render(Subject $subject, SubjectSummary $summary, ?Conversation $conversation): Response
    {
        $subject->load('latestIngestion')->loadCount('reviews');
        /** @var Ingestion|null $latest */
        $latest = $subject->latestIngestion;

        return Inertia::render('subjects/show', [
            'subject' => fn () => SubjectPresenter::present($subject),
            'ingestion' => fn () => $latest === null ? null : SubjectPresenter::ingestion($latest),
            'summary' => fn () => $summary->for($subject),
            'conversation' => fn () => $conversation === null ? null : ConversationPresenter::present($conversation),
            'questionMaxChars' => (int) config('ai.question_max_chars'),
        ]);
    }
}
