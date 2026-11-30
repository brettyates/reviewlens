<?php

namespace App\Models;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Claude request, written by AiCallRecorder whatever its outcome.
 *
 * @property int $id
 * @property AiPurpose $purpose
 * @property int|null $subject_id
 * @property int|null $ingestion_id
 * @property int|null $conversation_id
 * @property int|null $message_id
 * @property string $model
 * @property string|null $model_used
 * @property string $prompt_version
 * @property string|null $effort
 * @property int $max_tokens
 * @property array<string, mixed> $request_messages
 * @property array<string, mixed>|null $response_content
 * @property string|null $stop_reason
 * @property array<string, mixed>|null $stop_details
 * @property int $input_tokens
 * @property int $cache_creation_input_tokens
 * @property int $cache_read_input_tokens
 * @property int $output_tokens
 * @property string|null $cost_usd
 * @property array<string, mixed>|null $rates
 * @property int $latency_ms
 * @property string|null $anthropic_request_id
 * @property AiCallStatus $status
 * @property string|null $error
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'purpose', 'subject_id', 'ingestion_id', 'conversation_id', 'message_id', 'model', 'model_used',
    'prompt_version', 'effort', 'max_tokens', 'request_messages', 'response_content', 'stop_reason',
    'stop_details', 'input_tokens', 'cache_creation_input_tokens', 'cache_read_input_tokens',
    'output_tokens', 'cost_usd', 'rates', 'latency_ms', 'anthropic_request_id', 'status', 'error',
])]
class AiCall extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Ingestion, $this>
     */
    public function ingestion(): BelongsTo
    {
        return $this->belongsTo(Ingestion::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => AiPurpose::class,
            'status' => AiCallStatus::class,
            'max_tokens' => 'integer',
            'request_messages' => 'array',
            'response_content' => 'array',
            'stop_details' => 'array',
            'input_tokens' => 'integer',
            'cache_creation_input_tokens' => 'integer',
            'cache_read_input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_usd' => 'decimal:6',
            'rates' => 'array',
            'latency_ms' => 'integer',
        ];
    }
}
