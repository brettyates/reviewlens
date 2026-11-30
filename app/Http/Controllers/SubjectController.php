<?php

namespace App\Http\Controllers;

use App\Http\Presenters\SubjectPresenter;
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
        $subject->load('latestIngestion')->loadCount('reviews');
        /** @var Ingestion|null $latest */
        $latest = $subject->latestIngestion;

        return Inertia::render('subjects/show', [
            'subject' => fn () => SubjectPresenter::present($subject),
            'ingestion' => fn () => $latest === null ? null : SubjectPresenter::ingestion($latest),
            'summary' => fn () => $summary->for($subject),
        ]);
    }
}
