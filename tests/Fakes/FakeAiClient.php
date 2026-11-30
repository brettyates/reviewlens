<?php

namespace Tests\Fakes;

use App\Ai\Contracts\AiClient;
use App\Ai\Data\AiRequest;
use App\Ai\Data\AiResult;
use App\Ai\Exceptions\AiCallFailed;
use App\Enums\AiCallStatus;
use Throwable;

/**
 * Stands in for AiCallRecorder: returns queued results and records each request.
 * With nothing queued, a call fails as an API error would.
 */
class FakeAiClient implements AiClient
{
    /** @var list<AiResult|Throwable> */
    private array $queue = [];

    /** @var list<AiRequest> */
    public array $requests = [];

    /**
     * @param  array<string, mixed>  $data
     */
    public function respondWith(array $data): self
    {
        $this->queue[] = new AiResult(AiCallStatus::Ok, $data, (string) json_encode($data), 'end_turn', null, 'claude-opus-5-5');

        return $this;
    }

    public function refuse(string $category = 'cyber'): self
    {
        $this->queue[] = new AiResult(AiCallStatus::Refused, null, '', 'refusal', ['type' => 'refusal', 'category' => $category, 'explanation' => null], 'claude-opus-5-5');

        return $this;
    }

    public function fail(string $message = 'HTTP 529: OverloadedException Overloaded'): self
    {
        $this->queue[] = new AiCallFailed('The Claude request failed: '.$message);

        return $this;
    }

    public function send(AiRequest $request): AiResult
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? new AiCallFailed('FakeAiClient: no response queued.');

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }
}
