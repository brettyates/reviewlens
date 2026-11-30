<?php

namespace App\Ai;

use Anthropic\Beta\AnthropicBeta;
use Anthropic\Beta\Messages\BetaCacheControlEphemeral;
use Anthropic\Beta\Messages\BetaFallbackMessageIterationUsage;
use Anthropic\Beta\Messages\BetaJSONOutputFormat;
use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaMessageIterationUsage;
use Anthropic\Beta\Messages\BetaOutputConfig;
use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaRefusalStopDetails;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Beta\Messages\BetaTextBlockParam;
use Anthropic\Beta\Messages\BetaUsage;
use Anthropic\Beta\Messages\MessageCreateParams;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Ai\Contracts\AiClient;
use App\Ai\Data\AiRequest;
use App\Ai\Data\AiResult;
use App\Ai\Data\TokenUsage;
use App\Ai\Exceptions\AiCallFailed;
use App\Enums\AiCallStatus;
use App\Models\AiCall;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The only class that calls the Anthropic SDK. Every request writes one ai_calls row,
 * whether it succeeds, errors or is refused.
 */
class AiCallRecorder implements AiClient
{
    public function __construct(
        private readonly Client $client,
        private readonly CostCalculator $costs,
    ) {}

    public function send(AiRequest $request): AiResult
    {
        $started = hrtime(true);

        try {
            $response = $this->client->beta->messages->raw->create(params: $this->params($request));
            $message = $response->parse();
            $requestId = $response->getRequestID();
        } catch (Throwable $e) {
            $call = $this->record($request, $started, [
                'status' => AiCallStatus::Error,
                'error' => $this->describe($e),
                'anthropic_request_id' => $e instanceof APIException ? $e->getRequestID() : null,
            ], [new TokenUsage($request->model, 0, 0)]);

            throw new AiCallFailed('The Claude request failed: '.$this->describe($e), $call->id, $e);
        }

        $text = $this->text($message);
        $stopDetails = $this->stopDetails($message->stopDetails);
        [$status, $data, $error] = $this->outcome($request, $message, $text);

        $call = $this->record($request, $started, [
            'model_used' => $message->model,
            'response_content' => ['data' => $data, 'text' => $text],
            'stop_reason' => $message->stopReason,
            'stop_details' => $stopDetails,
            'input_tokens' => $message->usage->inputTokens,
            'cache_creation_input_tokens' => $message->usage->cacheCreationInputTokens ?? 0,
            'cache_read_input_tokens' => $message->usage->cacheReadInputTokens ?? 0,
            'output_tokens' => $message->usage->outputTokens,
            'anthropic_request_id' => $requestId,
            'status' => $status,
            'error' => $error,
        ], $this->usages($request, $message));

        if ($status === AiCallStatus::Error) {
            throw new AiCallFailed((string) $error, $call->id);
        }

        return new AiResult(
            status: $status,
            data: $data,
            text: $text,
            stopReason: $message->stopReason,
            stopDetails: $stopDetails,
            modelUsed: $message->model,
            aiCallId: $call->id,
        );
    }

    /**
     * The SDK's create params: instructions, then the reviews block in its own system block
     * (with a cache breakpoint only when asked for).
     */
    private function params(AiRequest $request): MessageCreateParams
    {
        $system = [BetaTextBlockParam::with(text: $request->systemPrompt)];

        if ($request->reviews !== null) {
            $system[] = BetaTextBlockParam::with(
                text: $request->reviews->text(),
                cacheControl: $request->cacheReviews ? BetaCacheControlEphemeral::with() : null,
            );
        }

        $outputConfig = $request->effort === null && $request->jsonSchema === null ? null : BetaOutputConfig::with(
            effort: $request->effort === null ? null : Effort::from($request->effort),
            format: $request->jsonSchema === null ? null : BetaJSONOutputFormat::with(schema: $request->jsonSchema),
        );

        $fallbacks = config("ai.fallbacks.{$request->model}");

        return MessageCreateParams::with(
            maxTokens: $request->maxTokens,
            messages: $request->messages,
            model: $request->model,
            fallbacks: $fallbacks === 'default' ? 'default' : null,
            outputConfig: $outputConfig,
            system: $system,
            betas: $fallbacks === 'default' ? [AnthropicBeta::SERVER_SIDE_FALLBACK_2026_07_01] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<TokenUsage>  $usages
     */
    private function record(AiRequest $request, int $started, array $attributes, array $usages): AiCall
    {
        $cost = $this->costs->cost($usages);

        if ($cost === null) {
            Log::warning('No configured rate for a Claude model; cost_usd left null.', [
                'models' => array_map(fn (TokenUsage $usage) => $usage->model, $usages),
            ]);
        }

        return AiCall::create([
            'purpose' => $request->purpose,
            'subject_id' => $request->subjectId,
            'ingestion_id' => $request->ingestionId,
            'conversation_id' => $request->conversationId,
            'message_id' => $request->messageId,
            'model' => $request->model,
            'prompt_version' => $request->promptVersion,
            'effort' => $request->effort,
            'max_tokens' => $request->maxTokens,
            'request_messages' => $this->loggedRequest($request),
            'cost_usd' => $cost?->usd,
            'rates' => $cost?->rates,
            'latency_ms' => (int) round((hrtime(true) - $started) / 1_000_000),
            ...$attributes,
        ]);
    }

    /**
     * The request as sent, with the reviews block replaced by its reference.
     *
     * @return array<string, mixed>
     */
    private function loggedRequest(AiRequest $request): array
    {
        $system = [['type' => 'text', 'text' => $request->systemPrompt]];

        if ($request->reviews !== null) {
            $system[] = ['type' => 'reviews', ...$request->reviews->reference(), 'cached' => $request->cacheReviews];
        }

        return [
            'system' => $system,
            'messages' => $request->messages,
            'output_schema' => $request->jsonSchema,
        ];
    }

    /**
     * @return array{0: AiCallStatus, 1: array<string, mixed>|null, 2: string|null}
     */
    private function outcome(AiRequest $request, BetaMessage $message, string $text): array
    {
        if ($message->stopReason === 'refusal') {
            return [AiCallStatus::Refused, null, null];
        }

        if ($message->stopReason === 'max_tokens' || $message->stopReason === 'model_context_window_exceeded') {
            return [AiCallStatus::Error, null, "The reply was cut off ({$message->stopReason})."];
        }

        if ($request->jsonSchema === null) {
            return [AiCallStatus::Ok, null, null];
        }

        $data = json_decode($text, true);

        if (! is_array($data) || array_is_list($data)) {
            return [AiCallStatus::Error, null, 'The reply was not the JSON object the schema asks for.'];
        }

        /** @var array<string, mixed> $data */
        return [AiCallStatus::Ok, $data, null];
    }

    private function text(BetaMessage $message): string
    {
        $parts = [];

        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $parts[] = $block->text;
            }
        }

        return implode('', $parts);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function stopDetails(?BetaRefusalStopDetails $details): ?array
    {
        if ($details === null) {
            return null;
        }

        return [
            'type' => $details->type,
            'category' => $details->category,
            'explanation' => $details->explanation,
        ];
    }

    /**
     * One entry per sampling pass. When a server-side fallback served the reply, each
     * iteration is costed at its own model's rates.
     *
     * @return list<TokenUsage>
     */
    private function usages(AiRequest $request, BetaMessage $message): array
    {
        $iterations = $message->usage->iterations ?? [];
        $fellBack = array_filter($iterations, fn (mixed $item) => $item instanceof BetaFallbackMessageIterationUsage) !== [];

        if (! $fellBack) {
            return [$this->usage($message->model, $message->usage)];
        }

        $usages = [];

        foreach ($iterations as $item) {
            if ($item instanceof BetaFallbackMessageIterationUsage || $item instanceof BetaMessageIterationUsage) {
                $usages[] = $this->usage($item->model ?? $request->model, $item);
            }
        }

        return $usages;
    }

    private function usage(string $model, BetaUsage|BetaMessageIterationUsage|BetaFallbackMessageIterationUsage $usage): TokenUsage
    {
        $written = $usage->cacheCreationInputTokens ?? 0;
        $split = $usage->cacheCreation;

        return new TokenUsage(
            model: $model,
            input: $usage->inputTokens,
            output: $usage->outputTokens,
            // Without a TTL breakdown, every write counts as a 5-minute one.
            cacheWrite5m: $split !== null ? $split->ephemeral5mInputTokens : $written,
            cacheWrite1h: $split !== null ? $split->ephemeral1hInputTokens : 0,
            cacheRead: $usage->cacheReadInputTokens ?? 0,
        );
    }

    private function describe(Throwable $e): string
    {
        $prefix = $e instanceof APIStatusException && $e->status !== null ? "HTTP {$e->status}: " : '';

        return Str::limit($prefix.class_basename($e).' '.$e->getMessage(), 500);
    }
}
