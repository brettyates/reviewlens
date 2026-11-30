<?php

use App\Support\BotFilter;
use Carbon\CarbonImmutable;

afterEach(fn () => CarbonImmutable::setTestNow());

it('estimates the Chrome ceiling as stable plus a margin', function () {
    // Anchor: Chrome 144 stable on 2026-01-13, margin 8.
    expect(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2026-01-13')))->toBe(152)
        ->and(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2026-02-09')))->toBe(152)
        ->and(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2026-02-10')))->toBe(153)
        ->and(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2026-10-14')))->toBe(161);
});

it('keeps raising the Chrome ceiling so real Chrome is never blocked', function () {
    expect(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2027-10-14')))->toBe(174)
        ->and(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2026-11-14')))
        ->toBeGreaterThan(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2026-10-14')));
});

it('rounds the Chrome ceiling down before the anchor', function () {
    expect(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2026-01-12')))->toBe(151)
        ->and(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2025-12-16')))->toBe(151)
        ->and(BotFilter::chromeVersionCeiling(CarbonImmutable::parse('2025-12-15')))->toBe(150);
});

it('uses today for the ceiling by default', function () {
    CarbonImmutable::setTestNow('2026-10-14 12:00:00');

    expect(BotFilter::chromeVersionCeiling())->toBe(161)
        ->and(BotFilter::isBot('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/160.0.0.0 Safari/537.36'))->toBeFalse()
        ->and(BotFilter::isBot('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/161.0.0.0 Safari/537.36'))->toBeTrue();
});

it('flags crawlers on the blocklist', function (string $ua) {
    expect(BotFilter::isBot($ua))->toBeTrue();
})->with([
    'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
    'AhrefsBot' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)'],
    'GPTBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)'],
    'bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'],
    'facebook preview' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'],
    'archive.org' => ['Mozilla/5.0 (compatible; archive.org_bot +http://archive.org/details/archive.org_bot)'],
    'generic spider' => ['example-spider/1.0'],
]);

it('flags empty user agents and scripted clients', function (?string $ua) {
    expect(BotFilter::isBot($ua))->toBeTrue();
})->with([
    'null' => [null],
    'empty' => [''],
    'blank' => ['   '],
    'curl' => ['curl/8.7.1'],
    'wget' => ['Wget/1.21.4'],
    'python-requests' => ['python-requests/2.32.3'],
    'python-urllib' => ['Python-urllib/3.12'],
    'httpx' => ['python-httpx/0.27.0'],
    'Go' => ['Go-http-client/2.0'],
    'Java' => ['Java/17.0.2'],
    'libwww-perl' => ['libwww-perl/6.72'],
    'okhttp' => ['okhttp/4.12.0'],
    'axios' => ['axios/1.7.2'],
    'node-fetch' => ['node-fetch/1.0 (+https://github.com/bitinn/node-fetch)'],
    'Scrapy' => ['Scrapy/2.11.2 (+https://scrapy.org)'],
    'headless Chrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36'],
]);

it('flags a Chrome version above the ceiling', function () {
    $fake = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/'
        .BotFilter::chromeVersionCeiling().'.0.0.0 Safari/537.36';

    expect(BotFilter::isBot($fake))->toBeTrue();
});

it('flags a fake Safari WebKit build', function (string $ua) {
    expect(BotFilter::isBot($ua))->toBeTrue();
})->with([
    'Safari/537' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Version/17.0 Safari/537.36'],
    'Safari/125' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile Safari/125.1'],
]);

it('lets real browsers through', function (string $ua) {
    expect(BotFilter::isBot($ua))->toBeFalse();
})->with([
    'Chrome on macOS' => [CHROME_UA],
    'Chrome on Android' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36'],
    'Safari on iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'],
    'Safari on macOS' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15'],
    'Firefox' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0'],
    'Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36 Edg/142.0.0.0'],
]);
