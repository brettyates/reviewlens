<?php

namespace App\Http\Responses;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Inertia `error` page with a real HTTP status, for 403s, 404s, 419s and 429s.
 */
class ErrorPage
{
    /**
     * Statuses the exception handler turns into this page, with their messages.
     */
    public const MESSAGES = [
        404 => 'We couldn’t find that page. The link may be wrong, or the app may no longer be saved here.',
        419 => 'This page expired while it was open. Reload it and try again.',
    ];

    /**
     * @param  array<string, string>  $headers
     */
    public static function response(Request $request, int $status, string $message, array $headers = []): Response
    {
        // A 404 for an unknown route never ran the web middleware. Give it the asset
        // version (so the next Inertia visit isn't a forced full reload) and the
        // search bar's storefronts, as HandleInertiaRequests would.
        $middleware = app(HandleInertiaRequests::class);
        Inertia::version(fn () => $middleware->version($request));
        Inertia::share('storefronts', fn () => HandleInertiaRequests::storefronts());

        $response = Inertia::render('error', [
            'status' => $status,
            'message' => $message,
        ])->toResponse($request)->setStatusCode($status);

        // From the exception handler the response skips the router's prepare(), which sets
        // the Content-Type; without it a browser shows the page as text.
        $response->prepare($request);

        $response->headers->add($headers);

        return $response;
    }

    /**
     * The 429 page, saying how long to wait.
     *
     * @param  array<string, string>  $headers
     */
    public static function tooManyRequests(Request $request, int $retryAfterSeconds, array $headers = []): Response
    {
        $minutes = max(1, (int) ceil($retryAfterSeconds / 60));
        $unit = $minutes === 1 ? 'minute' : 'minutes';

        return self::response($request, 429, "Too many requests. Try again in {$minutes} {$unit}.", $headers);
    }
}
