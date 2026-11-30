<?php

namespace App\Reviews\Contracts;

use App\Reviews\Data\NormalizedReview;
use App\Reviews\Data\SubjectRef;
use App\Reviews\Exceptions\UnnormalizableReview;

interface ReviewNormalizer
{
    /**
     * Map one raw provider entry to a NormalizedReview.
     *
     * @param  array<string, mixed>  $raw
     *
     * @throws UnnormalizableReview when the entry lacks an ID, rating or body.
     */
    public function normalize(array $raw, SubjectRef $ref): NormalizedReview;
}
