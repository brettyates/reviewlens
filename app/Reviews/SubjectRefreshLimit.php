<?php

namespace App\Reviews;

use App\Models\Subject;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Once per 10 minutes per subject, shared by the refresh button and by re-submitting a
 * saved subject from the home page, so both paths count against one limit.
 */
class SubjectRefreshLimit
{
    public const DECAY_SECONDS = 600;

    /**
     * Seconds until the subject can be refreshed again, or null when it can be now.
     */
    public static function retryAfter(Subject $subject): ?int
    {
        $key = self::key($subject);

        return RateLimiter::tooManyAttempts($key, 1) ? max(1, RateLimiter::availableIn($key)) : null;
    }

    public static function hit(Subject $subject): void
    {
        RateLimiter::hit(self::key($subject), self::DECAY_SECONDS);
    }

    private static function key(Subject $subject): string
    {
        return 'refresh-subject:'.$subject->id;
    }
}
