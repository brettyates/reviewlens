<?php

namespace App\Http\Controllers;

use App\Http\Responses\ErrorPage;
use App\Models\Subject;
use App\Reviews\Data\SubjectRef;
use App\Reviews\Exceptions\ProviderUnavailable;
use App\Reviews\ProviderRegistry;
use App\Reviews\StartIngestion;
use App\Reviews\SubjectRefreshLimit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RefreshSubjectController extends Controller
{
    public function __invoke(Request $request, Subject $subject, ProviderRegistry $registry, StartIngestion $start): RedirectResponse|Response
    {
        if (($wait = SubjectRefreshLimit::retryAfter($subject)) !== null) {
            return ErrorPage::tooManyRequests($request, $wait);
        }

        $provider = $registry->get($subject->provider);

        try {
            $details = $provider->lookup(new SubjectRef($subject->provider, $subject->external_id, $subject->locale));
        } catch (ProviderUnavailable) {
            // The details are a nicety here; the ingestion reports any outage itself.
            $details = null;
        }

        if ($details !== null) {
            $subject->update(Subject::attributesFrom($details));
        }

        $ingestion = $start($subject);
        SubjectRefreshLimit::hit($subject);

        return to_route('ingestions.show', $ingestion);
    }
}
