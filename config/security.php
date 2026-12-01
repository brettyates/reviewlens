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

];
