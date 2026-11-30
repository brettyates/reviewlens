<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Inertia `error` page with a real HTTP status, for 403s and 429s.
 */
class ErrorPage
{
    /**
     * @param  array<string, string>  $headers
     */
    public static function response(Request $request, int $status, string $message, array $headers = []): Response
    {
        $response = Inertia::render('error', [
            'status' => $status,
            'message' => $message,
        ])->toResponse($request)->setStatusCode($status);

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
