<?php

namespace App\Reviews;

use App\Models\Subject;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Once per `security.subject_refresh_seconds` (default 2 minutes) per subject, for the
 * refresh button. Re-submitting a saved subject only opens it (SavedSubjects), so it
 * neither checks nor uses this limit.
 */
class SubjectRefreshLimit
{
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
        RateLimiter::hit(self::key($subject), max(1, (int) config('security.subject_refresh_seconds')));
    }

    private static function key(Subject $subject): string
    {
        return 'refresh-subject:'.$subject->id;
    }
}
