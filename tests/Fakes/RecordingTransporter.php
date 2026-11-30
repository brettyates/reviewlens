<?php

namespace Tests\Fakes;

use PHPUnit\Framework\Assert;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A PSR-18 client for the Anthropic SDK that never touches the network: it returns queued
 * responses and records each request. A request with nothing queued fails the test.
 */
class RecordingTransporter implements ClientInterface
{
    /** @var list<ResponseInterface> */
    private array $responses = [];

    /** @var list<RequestInterface> */
    public array $requests = [];

    public function queue(ResponseInterface $response): self
    {
        $this->responses[] = $response;

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $response = array_shift($this->responses);

        if ($response === null) {
            Assert::fail('Unexpected Anthropic request to '.$request->getUri().': tests never call the live API.');
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    public function lastBody(): array
    {
        $request = end($this->requests);
        Assert::assertNotFalse($request, 'No Anthropic request was sent.');

        return json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }
}
