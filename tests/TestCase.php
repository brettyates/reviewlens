<?php

namespace Tests;

use Anthropic\Client;
use App\Ai\Contracts\AiClient;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeAiClient;
use Tests\Fakes\RecordingTransporter;

abstract class TestCase extends BaseTestCase
{
    protected FakeAiClient $ai;

    protected RecordingTransporter $anthropic;

    protected function setUp(): void
    {
        parent::setUp();

        // Tests never call Apple: any request without a matching fake fails.
        Http::preventStrayRequests();

        // Tests never call Anthropic: the SDK client sends through a transporter that fails
        // on any request nothing was queued for, and code that asks for AiClient gets a fake.
        $this->anthropic = new RecordingTransporter;
        $this->app->instance(Client::class, new Client(
            apiKey: 'test-key',
            requestOptions: ['transporter' => $this->anthropic, 'maxRetries' => 0],
        ));
        $this->ai = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->ai);
    }
}
