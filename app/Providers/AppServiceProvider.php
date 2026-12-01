<?php

namespace App\Providers;

use Anthropic\Client;
use App\Ai\AiCallRecorder;
use App\Ai\Contracts\AiClient;
use App\Http\Responses\ErrorPage;
use App\Logging\RedactIps;
use App\Reviews\Contracts\ReviewProvider;
use App\Reviews\ProviderRegistry;
use App\Reviews\SavedSubjects;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->redactIpsInLogs();

        $this->app->singleton(ProviderRegistry::class, function (Application $app): ProviderRegistry {
            /** @var list<class-string<ReviewProvider>> $providers */
            $providers = config('reviews.providers', []);

            return new ProviderRegistry(array_map(fn (string $class) => $app->make($class), $providers));
        });

        // The key is passed explicitly (even when empty), so the SDK never falls back to a
        // profile on disk. Only AiCallRecorder receives this client.
        $this->app->singleton(Client::class, fn (): Client => new Client(
            apiKey: (string) config('ai.api_key'),
            requestOptions: [
                'maxRetries' => (int) config('ai.max_retries'),
                'timeout' => (float) config('ai.timeout'),
            ],
        ));

        $this->app->bind(AiClient::class, AiCallRecorder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimits();
    }

    /**
     * Per-IP limits key on an HMAC of the IP, so no raw IP lands in the cache. Values are
     * in config/security.php; the per-subject refresh limit lives in SubjectRefreshLimit.
     */
    protected function configureRateLimits(): void
    {
        $byIp = fn (Request $request): string => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        $tooMany = fn (Request $request, array $headers) => ErrorPage::tooManyRequests(
            $request,
            (int) ($headers['Retry-After'] ?? 60),
            $headers,
        );

        // Submitting an app that is already saved only opens it, so it isn't counted.
        RateLimiter::for('ingest', fn (Request $request) => $request->routeIs('ingestions.store') && app(SavedSubjects::class)->forRequest($request) !== null
            ? Limit::none()
            : Limit::perHour((int) config('security.ingest_per_hour'))->by($byIp($request))->response($tooMany));
        RateLimiter::for('ask', fn (Request $request) => Limit::perHour((int) config('security.ask_per_hour'))->by($byIp($request))->response($tooMany));
    }

    /**
     * Adds the RedactIps tap to every configured log channel, including any the host
     * (Laravel Cloud) defines, so no channel can write a client IP.
     */
    protected function redactIpsInLogs(): void
    {
        /** @var array<string, array<string, mixed>> $channels */
        $channels = config('logging.channels', []);

        foreach ($channels as $name => $channel) {
            $taps = is_array($channel['tap'] ?? null) ? $channel['tap'] : [];

            if (! in_array(RedactIps::class, $taps, true)) {
                config(["logging.channels.{$name}.tap" => [...$taps, RedactIps::class]]);
            }
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
