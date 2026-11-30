<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Tells automated clients from real browsers by user agent. Used by the BlockBots
 * middleware on every route that spends money or calls Apple.
 */
class BotFilter
{
    private const BLOCKLIST = [
        'bot', 'crawler', 'spider', 'scraper', 'gptbot', 'SemrushBot', 'blex-crawler',
        'bingbot', 'Googlebot', 'Baiduspider', 'YandexBot', 'AhrefsBot', 'MJ12bot',
        'meta-externalagent', 'Amazonbot', 'Bytespider', 'facebookexternalhit',
        'Twitterbot', 'LinkedInBot', 'Slackbot', 'TelegramBot', 'Applebot',
        'DuckDuckBot', 'DotBot', 'YisouSpider', 'SeznamBot', 'CCBot', 'ia_archiver',
        'Wayback', 'archive.org', 'Google-Safety', 'AliyunSecBot',
    ];

    /**
     * HTTP libraries and headless browsers. Matched case-insensitively, since their
     * user agents vary in case (`Wget/`, `Python-urllib/`, `python-httpx/`).
     */
    private const SCRIPTED_CLIENTS = [
        'curl', 'wget', 'python-requests', 'python-urllib', 'httpx', 'go-http-client',
        'java/', 'libwww-perl', 'okhttp', 'axios', 'node-fetch', 'scrapy', 'headlesschrome',
    ];

    /** A known Chrome stable release, the anchor for estimating the current version. */
    private const CHROME_ANCHOR_VERSION = 144;

    private const CHROME_ANCHOR_DATE = '2026-01-13';

    /** Chrome ships a new stable major every 4 weeks. */
    private const CHROME_RELEASE_DAYS = 28;

    /**
     * Versions this far above estimated stable are treated as fake. Covers Beta/Dev/Canary
     * (stable + 1–3) and drift in the release estimate.
     */
    private const CHROME_MARGIN = 8;

    /**
     * The lowest Chrome major version treated as spoofed at $at (default now): estimated
     * stable plus a margin. Derived from the date so real visitors aren't blocked once
     * Chrome catches up with a hard-coded ceiling.
     */
    public static function chromeVersionCeiling(?CarbonInterface $at = null): int
    {
        $at = CarbonImmutable::instance($at ?? CarbonImmutable::now());
        $anchor = CarbonImmutable::parse(self::CHROME_ANCHOR_DATE);
        $releases = (int) floor($anchor->diffInDays($at, false) / self::CHROME_RELEASE_DAYS);

        return self::CHROME_ANCHOR_VERSION + $releases + self::CHROME_MARGIN;
    }

    public static function isBot(?string $userAgent): bool
    {
        $userAgent = trim((string) $userAgent);

        if ($userAgent === '') {
            return true;
        }

        foreach (self::BLOCKLIST as $token) {
            if (str_contains($userAgent, $token)) {
                return true;
            }
        }

        $lower = strtolower($userAgent);
        foreach (self::SCRIPTED_CLIENTS as $token) {
            if (str_contains($lower, $token)) {
                return true;
            }
        }

        // Fake Chrome: a major version above anything Google has shipped.
        if (preg_match('~Chrome/([0-9]+)\.[0-9]~', $userAgent, $chrome) === 1 && (int) $chrome[1] >= self::chromeVersionCeiling()) {
            return true;
        }

        // Fake Safari: real iOS and macOS Safari report a WebKit build of Safari/600 or above.
        return preg_match('~Version/[0-9]+\.[0-9]+.*Safari/[1-5][0-9]{2}\.~', $userAgent) === 1;
    }
}
