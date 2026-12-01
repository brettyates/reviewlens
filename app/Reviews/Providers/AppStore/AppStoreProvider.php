<?php

namespace App\Reviews\Providers\AppStore;

use App\Enums\SubjectKind;
use App\Reviews\Contracts\ReviewNormalizer;
use App\Reviews\Contracts\ReviewProvider;
use App\Reviews\Data\RawPage;
use App\Reviews\Data\SubjectDetails;
use App\Reviews\Data\SubjectRef;

class AppStoreProvider implements ReviewProvider
{
    public const KEY = 'app_store';

    private readonly AppStoreClient $client;

    private readonly AppStoreNormalizer $normalizer;

    /** @var array{base_url: string, user_agent: string, max_pages: int, timeout_seconds: int, retry_backoff_ms: list<int>, request_spacing_ms: int, gate_cache_store: string, lookup_max_wait_seconds: int, default_storefront: string, storefronts: array<string, string>} */
    private readonly array $config;

    public function __construct()
    {
        /** @var array{base_url: string, user_agent: string, max_pages: int, timeout_seconds: int, retry_backoff_ms: list<int>, request_spacing_ms: int, gate_cache_store: string, lookup_max_wait_seconds: int, default_storefront: string, storefronts: array<string, string>} $config */
        $config = config('reviews.app_store');
        $this->config = $config;
        $this->client = new AppStoreClient($config);
        $this->normalizer = new AppStoreNormalizer;
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function supports(string $url): bool
    {
        return AppStoreUrl::matches($url);
    }

    public function parseUrl(string $url): SubjectRef
    {
        $parsed = AppStoreUrl::parse($url, $this->config['storefronts']);

        return new SubjectRef(self::KEY, $parsed->appId, $parsed->storefront ?? $this->config['default_storefront']);
    }

    public function lookup(SubjectRef $ref): ?SubjectDetails
    {
        $result = $this->client->lookup($ref->externalId, $ref->locale);

        if ($result === null) {
            return null;
        }

        return new SubjectDetails(
            kind: SubjectKind::App,
            name: $this->string($result, 'trackName') ?? "App {$ref->externalId}",
            iconUrl: $this->string($result, 'artworkUrl512') ?? $this->string($result, 'artworkUrl100'),
            averageRating: is_numeric($result['averageUserRating'] ?? null) ? round((float) $result['averageUserRating'], 4) : null,
            ratingCount: is_numeric($result['userRatingCount'] ?? null) ? (int) $result['userRatingCount'] : null,
            metadata: [
                'developer' => $this->string($result, 'sellerName') ?? $this->string($result, 'artistName'),
                'genre' => $this->string($result, 'primaryGenreName'),
                'current_version' => $this->string($result, 'version'),
            ],
        );
    }

    public function fetchPage(SubjectRef $ref, int $page): RawPage
    {
        $json = $this->client->feedPage($ref->externalId, $ref->locale, $page);
        $feed = is_array($json['feed'] ?? null) ? $json['feed'] : [];
        $entry = $feed['entry'] ?? null;

        // Older feed versions sent a lone review as an object rather than a one-item array.
        $entries = match (true) {
            ! is_array($entry) => [],
            array_is_list($entry) => $entry,
            default => [$entry],
        };

        /** @var list<array<string, mixed>> $entries */
        $entries = array_values(array_filter($entries, 'is_array'));

        return new RawPage($entries, $entries === [] || $page >= $this->lastPage($feed));
    }

    public function subjectUrl(SubjectRef $ref): string
    {
        return "https://apps.apple.com/{$ref->locale}/app/id{$ref->externalId}";
    }

    public function maxPages(): int
    {
        return $this->config['max_pages'];
    }

    public function normalizer(): ReviewNormalizer
    {
        return $this->normalizer;
    }

    /**
     * The page the feed's `last` link points at, capped at max_pages.
     *
     * @param  array<array-key, mixed>  $feed
     */
    private function lastPage(array $feed): int
    {
        $links = is_array($feed['link'] ?? null) ? $feed['link'] : [];

        foreach ($links as $link) {
            $attributes = is_array($link) && is_array($link['attributes'] ?? null) ? $link['attributes'] : [];
            $href = $attributes['href'] ?? null;

            if (($attributes['rel'] ?? null) === 'last' && is_string($href) && preg_match('~/page=(\d+)/~', $href, $m) === 1) {
                return min((int) $m[1], $this->maxPages());
            }
        }

        return $this->maxPages();
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
