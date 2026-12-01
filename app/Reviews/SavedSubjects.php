<?php

namespace App\Reviews;

use App\Models\Subject;
use App\Reviews\Contracts\ReviewProvider;
use App\Reviews\Data\SubjectRef;
use App\Reviews\Exceptions\InvalidSubjectUrl;
use Illuminate\Http\Request;

/**
 * What a submitted link or app ID names, and whether that subject (same provider,
 * subject ID and storefront) is already saved. A saved one opens as it is: no lookup,
 * no ingestion, and it counts against neither rate limit.
 */
class SavedSubjects
{
    public function __construct(private readonly ProviderRegistry $registry) {}

    /**
     * The provider and subject the input names. Storefront: the one picked, else the
     * one in the URL, else the provider default. Never fetches anything.
     *
     * @return array{0: ReviewProvider, 1: SubjectRef}
     *
     * @throws InvalidSubjectUrl
     */
    public function resolve(string $input, ?string $country): array
    {
        [$provider, $ref] = $this->registry->resolve($input);

        if ($country !== null && $country !== '') {
            $ref = $ref->withLocale(strtolower($country));
        }

        return [$provider, $ref];
    }

    public function find(SubjectRef $ref): ?Subject
    {
        return Subject::query()
            ->where('provider', $ref->provider)
            ->where('external_id', $ref->externalId)
            ->where('locale', $ref->locale)
            ->first();
    }

    /**
     * The saved subject a store-ingestion request names, or null (also for invalid input,
     * which validation reports later).
     */
    public function forRequest(Request $request): ?Subject
    {
        $input = $request->input('url');
        $country = $request->input('country');

        if (! is_string($input) || ($country !== null && ! is_string($country))) {
            return null;
        }

        try {
            return $this->find($this->resolve($input, $country)[1]);
        } catch (InvalidSubjectUrl) {
            return null;
        }
    }
}
