<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreIngestionRequest;
use App\Models\Ingestion;
use App\Models\Subject;
use App\Reviews\Exceptions\InvalidSubjectUrl;
use App\Reviews\Exceptions\ProviderUnavailable;
use App\Reviews\SavedSubjects;
use App\Reviews\StartIngestion;
use App\Reviews\SubjectRefreshLimit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class IngestionController extends Controller
{
    public function store(StoreIngestionRequest $request, SavedSubjects $saved, StartIngestion $start): RedirectResponse
    {
        try {
            [$provider, $ref] = $saved->resolve(
                $request->string('url')->toString(),
                $request->filled('country') ? $request->string('country')->toString() : null,
            );
        } catch (InvalidSubjectUrl $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        // A saved app opens as it is, like picking it from History: no lookup, no
        // ingestion, no refresh limit. The workbench's Refresh reviews re-ingests.
        $existing = $saved->find($ref);

        if ($existing !== null) {
            return to_route('subjects.show', $existing);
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

        $start($subject);
        SubjectRefreshLimit::hit($subject);

        return to_route('subjects.show', $subject);
    }

    /**
     * The old progress page: progress now shows on the workbench, so old links land there.
     */
    public function show(Ingestion $ingestion): RedirectResponse
    {
        return to_route('subjects.show', $ingestion->subject_id);
    }
}
