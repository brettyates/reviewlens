<?php

namespace App\Reviews\Data;

/**
 * Identifies a subject on one provider. For the App Store, `locale` is the storefront (`us`).
 */
final readonly class SubjectRef
{
    public function __construct(
        public string $provider,
        public string $externalId,
        public string $locale,
    ) {}

    public function withLocale(string $locale): self
    {
        return new self($this->provider, $this->externalId, $locale);
    }
}
