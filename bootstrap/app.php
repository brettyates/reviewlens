<?php

use App\Http\Middleware\BlockBots;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Responses\ErrorPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Laravel Cloud's proxy sits in front of the app; trust it so per-IP limits see the client.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'block-bots' => BlockBots::class,
        ]);

        // Global, so error pages for unmatched routes get the headers too.
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // 404 and 419 get the branded Inertia error page. 500 and 503 use the static Blade
        // views in resources/views/errors/, which need no Vite build, session or database.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            if ($request->expectsJson() || ! array_key_exists($response->getStatusCode(), ErrorPage::MESSAGES)) {
                return $response;
            }

            return ErrorPage::response($request, $response->getStatusCode(), ErrorPage::MESSAGES[$response->getStatusCode()]);
        });
    })->create();
