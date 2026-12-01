<?php

namespace App\Reviews\Providers\AppStore;

use App\Reviews\Exceptions\InvalidSubjectUrl;

/**
 * Reads the app ID and optional storefront from a pasted App Store link, or a bare app ID
 * (`284882215` or `id284882215`, which has no storefront). Never fetches it: the client
 * builds its own requests to Apple's fixed host from the ID alone.
 */
final readonly class AppStoreUrl
{
    private const HOSTS = ['apps.apple.com', 'itunes.apple.com'];

    private const BARE_ID = '/^(?:id)?(\d{1,15})$/i';

    private function __construct(
        public string $appId,
        public ?string $storefront,
    ) {}

    /**
     * Whether the input is a bare app ID, or a URL on an App Store host, over http(s),
     * without user info or a port.
     */
    public static function matches(string $url): bool
    {
        return self::bareId($url) !== null || self::path($url) !== null;
    }

    /**
     * @param  array<string, string>  $storefronts  Known storefront codes => names; any other `{cc}` is ignored.
     *
     * @throws InvalidSubjectUrl
     */
    public static function parse(string $url, array $storefronts): self
    {
        $bareId = self::bareId($url);

        if ($bareId !== null) {
            return new self($bareId, null);
        }

        $path = self::path($url);

        if ($path === null) {
            throw new InvalidSubjectUrl('Paste an App Store link or app ID.');
        }

        $segments = array_values(array_filter(explode('/', $path), fn (string $s) => $s !== ''));

        $appId = null;
        foreach ($segments as $segment) {
            if (preg_match('/^id(\d{1,15})$/', $segment, $m) === 1) {
                $appId = ltrim($m[1], '0');
            }
        }

        if ($appId === null || $appId === '') {
            throw new InvalidSubjectUrl('That App Store link has no app ID. Copy the link from the app’s page; it ends in “id” and a number.');
        }

        // An app ID was found, so there is at least one segment.
        $storefront = null;
        $first = strtolower($segments[0]);
        if (preg_match('/^[a-z]{2}$/', $first) === 1 && array_key_exists($first, $storefronts)) {
            $storefront = $first;
        }

        return new self($appId, $storefront);
    }

    /**
     * The app ID when the input is a bare, non-zero ID (optionally `id`-prefixed), else null.
     */
    private static function bareId(string $input): ?string
    {
        if (preg_match(self::BARE_ID, trim($input), $m) !== 1) {
            return null;
        }

        $id = ltrim($m[1], '0');

        return $id === '' ? null : $id;
    }

    /**
     * The URL's path when it is an App Store link, else null.
     */
    private static function path(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || preg_match('/[\s\\\\]/', $url) === 1) {
            return null;
        }

        if (! str_contains($url, '://')) {
            $url = 'https://'.$url;
        }

        $parts = parse_url($url);

        if ($parts === false
            || ! isset($parts['scheme'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            || ! in_array(strtolower($parts['host'] ?? ''), self::HOSTS, true)) {
            return null;
        }

        return $parts['path'] ?? '';
    }
}
