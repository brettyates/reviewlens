<?php

use App\Reviews\Exceptions\InvalidSubjectUrl;
use App\Reviews\Providers\AppStore\AppStoreUrl;
use Illuminate\Support\Facades\Http;

function storefronts(): array
{
    return config('reviews.app_store.storefronts');
}

it('reads the app ID and storefront from valid App Store links', function (string $url, string $appId, ?string $storefront) {
    $parsed = AppStoreUrl::parse($url, storefronts());

    expect($parsed->appId)->toBe($appId)
        ->and($parsed->storefront)->toBe($storefront);

    Http::assertNothingSent();
})->with([
    'full link' => ['https://apps.apple.com/us/app/facebook/id284882215', '284882215', 'us'],
    'no slug, no storefront' => ['https://apps.apple.com/app/id284882215', '284882215', null],
    'another storefront' => ['https://apps.apple.com/gb/app/facebook/id284882215', '284882215', 'gb'],
    'uppercase storefront' => ['https://apps.apple.com/GB/app/facebook/id284882215', '284882215', 'gb'],
    'trailing slash' => ['https://apps.apple.com/us/app/facebook/id284882215/', '284882215', 'us'],
    'query and fragment' => ['https://apps.apple.com/us/app/facebook/id284882215?platform=iphone&see-all=reviews#top', '284882215', 'us'],
    'legacy itunes link' => ['https://itunes.apple.com/us/app/facebook/id284882215?mt=8', '284882215', 'us'],
    'legacy without storefront' => ['http://itunes.apple.com/app/id284882215?mt=8', '284882215', null],
    'uppercase host' => ['HTTPS://APPS.APPLE.COM/us/app/facebook/id284882215', '284882215', 'us'],
    'no scheme' => ['apps.apple.com/us/app/facebook/id284882215', '284882215', 'us'],
    'surrounding whitespace' => ["  https://apps.apple.com/us/app/facebook/id284882215\n", '284882215', 'us'],
    'unknown storefront is ignored' => ['https://apps.apple.com/zz/app/facebook/id284882215', '284882215', null],
    'bare app ID' => ['284882215', '284882215', null],
    'bare id-prefixed app ID, padded' => [' id284882215 ', '284882215', null],
    'bare uppercase ID prefix' => ['ID284882215', '284882215', null],
    'bare ID with leading zeros' => ['000284882215', '284882215', null],
]);

it('recognises a bare app ID as App Store input', function (string $input) {
    expect(AppStoreUrl::matches($input))->toBeTrue();
})->with(['284882215', ' id284882215 ', '1']);

it('rejects links that are not App Store app links', function (string $url) {
    expect(AppStoreUrl::matches($url))->toBeFalse();
    expect(fn () => AppStoreUrl::parse($url, storefronts()))
        ->toThrow(InvalidSubjectUrl::class, 'Paste an App Store link or app ID.');

    Http::assertNothingSent();
})->with([
    'lookalike suffix' => ['https://apps.apple.com.evil.example/us/app/x/id284882215'],
    'lookalike prefix' => ['https://evilapps.apple.com/us/app/x/id284882215'],
    'hyphenated host' => ['https://apps-apple.com/us/app/x/id284882215'],
    'user info' => ['https://user@apps.apple.com/us/app/x/id284882215'],
    'user info hiding the host' => ['https://apps.apple.com@evil.example/us/app/x/id284882215'],
    'explicit port' => ['https://apps.apple.com:8443/us/app/x/id284882215'],
    'other scheme' => ['ftp://apps.apple.com/us/app/x/id284882215'],
    'javascript scheme' => ['javascript:alert(1)//apps.apple.com/id1'],
    'google play' => ['https://play.google.com/store/apps/details?id=com.facebook.katana'],
    'other host' => ['https://example.com/us/app/facebook/id284882215'],
    'backslash trick' => ['https://apps.apple.com\\@evil.example/id284882215'],
    'empty' => [''],
    'zero is no app ID' => ['0'],
    'all zeros' => ['id000'],
    'digits and letters' => ['12ab'],
    'too many digits' => ['1234567890123456'],
    'two IDs' => ['284882215 284882216'],
    'negative' => ['-284882215'],
]);

it('rejects App Store links without an app ID', function (string $url) {
    expect(fn () => AppStoreUrl::parse($url, storefronts()))
        ->toThrow(InvalidSubjectUrl::class, 'has no app ID');
})->with([
    'developer page' => ['https://apps.apple.com/us/developer/meta-platforms-inc/id284882218x'],
    'home page' => ['https://apps.apple.com/us/'],
    'id only in the query' => ['https://itunes.apple.com/lookup?id=284882215'],
    'id without digits' => ['https://apps.apple.com/us/app/facebook/idabc'],
]);
