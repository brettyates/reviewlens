<?php

namespace App\Reviews\Contracts;

use App\Reviews\Data\RawPage;
use App\Reviews\Data\SubjectDetails;
use App\Reviews\Data\SubjectRef;
use App\Reviews\Exceptions\InvalidSubjectUrl;
use App\Reviews\Exceptions\ProviderUnavailable;

/**
 * A review source. Only the provider and its normalizer read the source's raw shape;
 * everything downstream works from SubjectDetails and NormalizedReview.
 */
interface ReviewProvider
{
    /** Stable key stored on subjects, e.g. `app_store`. */
    public function key(): string;

    /** Whether this provider recognises the URL. Never fetches it. */
    public function supports(string $url): bool;

    /**
     * Read the subject ID and locale from a pasted URL. Never fetches it.
     *
     * @throws InvalidSubjectUrl with a user-facing message.
     */
    public function parseUrl(string $url): SubjectRef;

    /**
     * The subject's details, or null when the provider has no such subject.
     *
     * @throws ProviderUnavailable
     */
    public function lookup(SubjectRef $ref): ?SubjectDetails;

    /**
     * One page (1-based) of raw review entries.
     *
     * @throws ProviderUnavailable
     */
    public function fetchPage(SubjectRef $ref, int $page): RawPage;

    /**
     * The subject's public page on the source (e.g. its App Store listing), for crediting
     * and linking. Built from the ref only, never from a pasted URL.
     */
    public function subjectUrl(SubjectRef $ref): string;

    /** The deepest page the provider serves. */
    public function maxPages(): int;

    public function normalizer(): ReviewNormalizer;
}
