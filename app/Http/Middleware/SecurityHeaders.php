<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every web response, including an enforced Content-Security-Policy.
 * Scripts need the per-request nonce Vite stamps on its tags; inline styles stay allowed
 * (`@fonts` and Recharts write them). CSP_REPORT_ONLY=true sends the policy as
 * Report-Only instead, the fallback if Cloudflare's injected script is ever blocked.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        if ($this->skipsPolicy($response)) {
            return $response;
        }

        $header = config('security.csp_report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
        $response->headers->set($header, self::policy($nonce));

        return $response;
    }

    public static function policy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: https://*.mzstatic.com",
            "font-src 'self'",
            "connect-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }

    /**
     * Local development only: the Vite dev server (another origin, plus its HMR socket and
     * React refresh preamble) and Laravel's debug error page would both be blocked.
     */
    private function skipsPolicy(Response $response): bool
    {
        return Vite::isRunningHot()
            || (config('app.debug') && $response->getStatusCode() >= 500);
    }
}
