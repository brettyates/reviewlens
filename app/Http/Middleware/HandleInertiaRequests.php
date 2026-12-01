<?php

namespace App\Http\Middleware;

use App\Http\Presenters\SubjectPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // The search bar is on every page, so its storefront list is shared.
            'storefronts' => fn () => self::storefronts(),
            // Loaded only when the History sheet opens (a partial reload asking for it).
            'history' => Inertia::optional(fn () => SubjectPresenter::history()),
        ];
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public static function storefronts(): array
    {
        /** @var array<string, string> $storefronts */
        $storefronts = config('reviews.app_store.storefronts');

        return array_values(collect($storefronts)
            ->map(fn (string $name, string $code) => ['code' => $code, 'name' => $name])
            ->sortBy('name')
            ->all());
    }
}
