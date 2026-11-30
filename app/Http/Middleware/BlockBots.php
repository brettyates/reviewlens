<?php

namespace App\Http\Middleware;

use App\Http\Responses\ErrorPage;
use App\Support\BotFilter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns away crawlers, scripted clients and spoofed browsers before they reach a route
 * that calls Apple or Claude.
 */
class BlockBots
{
    public function handle(Request $request, Closure $next): Response
    {
        if (BotFilter::isBot($request->userAgent())) {
            return ErrorPage::response($request, 403, "Automated requests aren't allowed.");
        }

        return $next($request);
    }
}
