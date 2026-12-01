<?php

namespace Tests\Fakes;

use App\Ai\Contracts\AiClient;
use App\Ai\Data\AiRequest;
use App\Ai\Data\AiResult;
use App\Ai\Exceptions\AiCallFailed;
use App\Enums\AiCallStatus;
use Closure;
use Throwable;

/**
 * Stands in for AiCallRecorder: returns queued results and records each request.
 * With nothing queued, a call fails as an API error would.
 */
class FakeAiClient implements AiClient
{
    /** @var list<AiResult|Throwable> */
    private array $queue = [];

    /** @var array<string, list<AiResult|Throwable>> results for one prompt file, whatever the call order */
    private array $byPrompt = [];

    /** @var list<AiRequest> */
    public array $requests = [];

    /** @var (Closure(string): string)|null rewrites a queued reply's text and data at send time */
    public ?Closure $rewrite = null;

    /**
     * Queue a result for requests using one prompt file (e.g. 'analyst.md'), so parallel calls
     * get the right reply whatever order they run in.
     *
     * @param  array<string, mixed>|null  $data  null with $refuse/$fail
     */
    public function respondFor(string $promptFile, ?array $data, ?string $refuse = null, ?string $fail = null, string $model = 'claude-sonnet-5-5'): self
    {
        $this->byPrompt[$promptFile][] = match (true) {
            $fail !== null => new AiCallFailed('The Claude request failed: '.$fail),
            $refuse !== null => new AiResult(AiCallStatus::Refused, null, '', 'refusal', ['type' => 'refusal', 'category' => $refuse, 'explanation' => null], $model),
            default => new AiResult(AiCallStatus::Ok, $data, (string) json_encode($data), 'end_turn', null, $model),
        };

        return $this;
    }

    /**
     * @return list<AiRequest>
     */
    public function requestsFor(string $promptFile): array
    {
        return array_values(array_filter($this->requests, fn (AiRequest $request) => str_starts_with($request->promptVersion, $promptFile.'@')));
    }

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
        $file = strstr($request->promptVersion, '@', true) ?: $request->promptVersion;
        $next = isset($this->byPrompt[$file]) && $this->byPrompt[$file] !== []
            ? array_shift($this->byPrompt[$file])
            : (array_shift($this->queue) ?? new AiCallFailed('FakeAiClient: no response queued.'));

        if ($next instanceof Throwable) {
            throw $next;
        }

        if ($this->rewrite !== null && $next->data !== null) {
            $data = json_decode(($this->rewrite)((string) json_encode($next->data)), true);

            return new AiResult($next->status, $data, (string) json_encode($data), $next->stopReason, $next->stopDetails, $next->modelUsed, $next->aiCallId);
        }

        return $next;
    }
}
