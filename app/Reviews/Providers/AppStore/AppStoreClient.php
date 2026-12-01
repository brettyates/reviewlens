<?php

namespace App\Reviews\Providers\AppStore;

use App\Reviews\Exceptions\ProviderUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * Calls Apple's lookup and customer-reviews endpoints. Every request is built from config
 * plus a numeric app ID, a known storefront and a page number: never from user input.
 */
class AppStoreClient
{
    private readonly AppStoreGate $gate;

    /**
     * @param  array{base_url: string, user_agent: string, max_pages: int, timeout_seconds: int, retry_backoff_ms: list<int>, request_spacing_ms: int, gate_cache_store: string, lookup_max_wait_seconds: int, storefronts: array<string, string>}  $config
     */
    public function __construct(private readonly array $config)
    {
        $this->gate = new AppStoreGate($config['request_spacing_ms'], $config['gate_cache_store']);
    }

    /**
     * The lookup result for the app, or null when Apple has no such app in that storefront.
     *
     * @return array<string, mixed>|null
     */
    public function lookup(string $appId, string $storefront): ?array
    {
        $this->guard($appId, $storefront);

        // Lookups run inside a web request, so they wait only briefly for the gate.
        $json = $this->get('/lookup', ['id' => $appId, 'country' => $storefront], 'the app lookup', $this->config['lookup_max_wait_seconds']);
        $results = is_array($json['results'] ?? null) ? $json['results'] : [];
        $first = $results[0] ?? null;

        return is_array($first) && isset($first['trackName']) ? $first : null;
    }

    /**
     * One decoded page of the reviews feed.
     *
     * @return array<string, mixed>
     */
    public function feedPage(string $appId, string $storefront, int $page): array
    {
        $this->guard($appId, $storefront);

        if ($page < 1 || $page > $this->config['max_pages']) {
            throw new InvalidArgumentException("The feed only serves pages 1–{$this->config['max_pages']}.");
        }

        return $this->get(
            "/{$storefront}/rss/customerreviews/page={$page}/id={$appId}/sortby=mostrecent/json",
            [],
            "page {$page} of the review feed",
            null,
        );
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query, string $what, ?int $maxWaitSeconds): array
    {
        try {
            $response = $this->request($maxWaitSeconds)->get($path, $query);
        } catch (ConnectionException) {
            throw new ProviderUnavailable("Couldn't reach the App Store for {$what}. Try again later.");
        } catch (RequestException $e) {
            throw new ProviderUnavailable("The App Store returned HTTP {$e->response->status()} for {$what}. Try again later.");
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new ProviderUnavailable("The App Store sent an unreadable response for {$what}.");
        }

        /** @var array<string, mixed> $json */
        return $json;
    }

    /**
     * The gate runs as request middleware, so every attempt, retries included, waits for it.
     */
    private function request(?int $maxWaitSeconds): PendingRequest
    {
        return Http::baseUrl($this->config['base_url'])
            ->withRequestMiddleware(function (RequestInterface $request) use ($maxWaitSeconds): RequestInterface {
                $this->gate->wait($maxWaitSeconds);

                return $request;
            })
            ->withUserAgent($this->config['user_agent'])
            ->acceptJson()
            ->timeout($this->config['timeout_seconds'])
            ->retry(
                $this->config['retry_backoff_ms'],
                0,
                fn (Throwable $e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $this->isRetryable($e->response)),
            );
    }

    private function isRetryable(Response $response): bool
    {
        return $response->status() === 429 || $response->serverError();
    }

    private function guard(string $appId, string $storefront): void
    {
        if (preg_match('/^[1-9]\d{0,14}$/', $appId) !== 1) {
            throw new InvalidArgumentException('An App Store app ID is numeric.');
        }

        if (! array_key_exists($storefront, $this->config['storefronts'])) {
            throw new InvalidArgumentException("Unknown App Store storefront: {$storefront}.");
        }
    }
}
