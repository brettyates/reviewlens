<?php

namespace App\Reviews;

use App\Reviews\Contracts\ReviewProvider;
use App\Reviews\Data\SubjectRef;
use App\Reviews\Exceptions\InvalidSubjectUrl;
use InvalidArgumentException;

/**
 * The review providers listed in config/reviews.php, and which one handles a pasted URL.
 */
class ProviderRegistry
{
    /** @var array<string, ReviewProvider> */
    private array $providers = [];

    /**
     * @param  iterable<ReviewProvider>  $providers
     */
    public function __construct(iterable $providers)
    {
        foreach ($providers as $provider) {
            $this->providers[$provider->key()] = $provider;
        }
    }

    /**
     * The first provider that recognises the URL, and the subject it names. Never fetches the URL.
     *
     * @return array{0: ReviewProvider, 1: SubjectRef}
     *
     * @throws InvalidSubjectUrl
     */
    public function resolve(string $url): array
    {
        foreach ($this->providers as $provider) {
            if ($provider->supports($url)) {
                return [$provider, $provider->parseUrl($url)];
            }
        }

        throw new InvalidSubjectUrl('Paste an App Store link or app ID.');
    }

    public function get(string $key): ReviewProvider
    {
        return $this->providers[$key] ?? throw new InvalidArgumentException("No review provider is registered as [{$key}].");
    }

    /**
     * @return array<string, ReviewProvider>
     */
    public function all(): array
    {
        return $this->providers;
    }
}
