<?php

namespace App\Providers;

use App\Http\Responses\ErrorPage;
use App\Reviews\Contracts\ReviewProvider;
use App\Reviews\ProviderRegistry;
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
        $this->app->singleton(ProviderRegistry::class, function (Application $app): ProviderRegistry {
            /** @var list<class-string<ReviewProvider>> $providers */
            $providers = config('reviews.providers', []);

            return new ProviderRegistry(array_map(fn (string $class) => $app->make($class), $providers));
        });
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
     * Per-IP limits key on an HMAC of the IP, so no raw IP lands in the cache. The
     * once-per-10-minutes refresh limit per subject lives in SubjectRefreshLimit.
     */
    protected function configureRateLimits(): void
    {
        $byIp = fn (Request $request): string => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        $tooMany = fn (Request $request, array $headers) => ErrorPage::tooManyRequests(
            $request,
            (int) ($headers['Retry-After'] ?? 60),
            $headers,
        );

        RateLimiter::for('ingest', fn (Request $request) => Limit::perHour(5)->by($byIp($request))->response($tooMany));
        RateLimiter::for('ask', fn (Request $request) => Limit::perHour(20)->by($byIp($request))->response($tooMany));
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
