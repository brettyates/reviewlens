<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content-Security-Policy
    |--------------------------------------------------------------------------
    |
    | SecurityHeaders enforces the policy by default. Set CSP_REPORT_ONLY=true to send it
    | as Content-Security-Policy-Report-Only instead: the fallback if a script the edge
    | injects (Cloudflare) is ever blocked. The other security headers are always sent.
    |
    */

    'csp_report_only' => (bool) env('CSP_REPORT_ONLY', false),

    /*
    |--------------------------------------------------------------------------
    | Rate limits
    |--------------------------------------------------------------------------
    |
    | Per IP (keyed on a hash): ingestions (new apps and refreshes) and questions, per
    | hour. Per subject: seconds between refreshes, shared by the refresh button and
    | re-submitting a saved app. Loose enough for one analyst testing many apps; the
    | Apple request gate (APPLE_REQUEST_SPACING_MS) and the daily AI spend cap still
    | bound the cost of abuse.
    |
    */

    'ingest_per_hour' => (int) env('RATE_LIMIT_INGEST_PER_HOUR', 30),
    'ask_per_hour' => (int) env('RATE_LIMIT_ASK_PER_HOUR', 20),
    'subject_refresh_seconds' => (int) env('RATE_LIMIT_SUBJECT_REFRESH_SECONDS', 120),

];
