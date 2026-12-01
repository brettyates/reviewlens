<?php

use App\Reviews\Exceptions\InvalidSubjectUrl;
use App\Reviews\ProviderRegistry;
use App\Reviews\Providers\AppStore\AppStoreProvider;
use Illuminate\Support\Facades\Http;

it('resolves App Store links to the App Store provider without fetching anything', function (string $url, string $locale) {
    [$provider, $ref] = app(ProviderRegistry::class)->resolve($url);

    expect($provider)->toBeInstanceOf(AppStoreProvider::class)
        ->and($provider->key())->toBe('app_store')
        ->and($ref->provider)->toBe('app_store')
        ->and($ref->externalId)->toBe('284882215')
        ->and($ref->locale)->toBe($locale);

    Http::assertNothingSent();
})->with([
    ['https://apps.apple.com/us/app/facebook/id284882215', 'us'],
    ['https://apps.apple.com/gb/app/facebook/id284882215', 'gb'],
    ['https://apps.apple.com/app/id284882215', 'us'],
    ['https://itunes.apple.com/de/app/facebook/id284882215?mt=8', 'de'],
    'bare app ID (default storefront)' => ['284882215', 'us'],
    'bare id-prefixed app ID' => ['id284882215', 'us'],
]);

it('rejects links no provider supports', function (string $url) {
    expect(fn () => app(ProviderRegistry::class)->resolve($url))
        ->toThrow(InvalidSubjectUrl::class, 'Paste an App Store link or app ID.');

    Http::assertNothingSent();
})->with([
    'google play' => ['https://play.google.com/store/apps/details?id=com.facebook.katana'],
    'yelp' => ['https://www.yelp.com/biz/some-restaurant-san-francisco'],
    'junk' => ['not a link at all'],
]);

it('looks providers up by key', function () {
    $registry = app(ProviderRegistry::class);

    expect($registry->get('app_store'))->toBeInstanceOf(AppStoreProvider::class)
        ->and(array_keys($registry->all()))->toBe(['app_store']);

    expect(fn () => $registry->get('google_play'))->toThrow(InvalidArgumentException::class);
});
