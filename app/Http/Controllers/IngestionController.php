<?php

namespace App\Http\Controllers;

use App\Http\Presenters\SubjectPresenter;
use App\Http\Requests\StoreIngestionRequest;
use App\Http\Responses\ErrorPage;
use App\Models\Ingestion;
use App\Models\Subject;
use App\Reviews\Exceptions\InvalidSubjectUrl;
use App\Reviews\Exceptions\ProviderUnavailable;
use App\Reviews\ProviderRegistry;
use App\Reviews\StartIngestion;
use App\Reviews\SubjectRefreshLimit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class IngestionController extends Controller
{
    public function store(StoreIngestionRequest $request, ProviderRegistry $registry, StartIngestion $start): RedirectResponse|HttpResponse
    {
        try {
            [$provider, $ref] = $registry->resolve($request->string('url')->toString());
        } catch (InvalidSubjectUrl $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        // Storefront: the one picked, else the one in the URL, else the provider default.
        if ($request->filled('country')) {
            $ref = $ref->withLocale($request->string('country')->lower()->toString());
        }

        $existing = Subject::query()
            ->where('provider', $ref->provider)
            ->where('external_id', $ref->externalId)
            ->where('locale', $ref->locale)
            ->first();

        // Submitting a saved subject is a refresh, so it shares the refresh limit.
        if ($existing !== null && ($wait = SubjectRefreshLimit::retryAfter($existing)) !== null) {
            return ErrorPage::tooManyRequests($request, $wait);
        }

        try {
            $details = $provider->lookup($ref);
        } catch (ProviderUnavailable $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        if ($details === null) {
            /** @var array<string, string> $storefronts */
            $storefronts = config('reviews.app_store.storefronts');
            $country = $storefronts[$ref->locale] ?? strtoupper($ref->locale);

            throw ValidationException::withMessages(['url' => "App not found in the {$country} App Store."]);
        }

        $subject = Subject::updateOrCreate(
            ['provider' => $ref->provider, 'external_id' => $ref->externalId, 'locale' => $ref->locale],
            Subject::attributesFrom($details),
        );

        $ingestion = $start($subject);
        SubjectRefreshLimit::hit($subject);

        return to_route('ingestions.show', $ingestion);
    }

    public function show(Ingestion $ingestion): Response
    {
        $ingestion->load('subject');
        $subject = $ingestion->subject;
        $subject->loadCount('reviews');

        return Inertia::render('ingestions/show', [
            'subject' => SubjectPresenter::present($subject),
            'ingestion' => SubjectPresenter::ingestion($ingestion),
        ]);
    }
}
