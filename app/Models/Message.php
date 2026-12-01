<?php

namespace App\Models;

use App\Enums\DeclineCategory;
use App\Enums\MessageOutcome;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use Carbon\CarbonImmutable;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One turn of a conversation. An assistant message starts pending and is filled in by the
 * AnswerQuestion job.
 *
 * @property int $id
 * @property int $conversation_id
 * @property MessageRole $role
 * @property MessageStatus $status
 * @property string $content
 * @property string|null $error
 * @property list<int> $cited_review_ids
 * @property MessageOutcome|null $outcome
 * @property DeclineCategory|null $decline_category
 * @property array<string, mixed>|null $guard
 * @property string|null $total_cost_usd
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Conversation $conversation
 */
#[Fillable(['conversation_id', 'role', 'status', 'content', 'error', 'cited_review_ids', 'outcome', 'decline_category', 'guard', 'total_cost_usd'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'done',
        'content' => '',
        'cited_review_ids' => '[]',
    ];

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return HasMany<AiCall, $this>
     */
    public function aiCalls(): HasMany
    {
        return $this->hasMany(AiCall::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'status' => MessageStatus::class,
            'cited_review_ids' => 'array',
            'outcome' => MessageOutcome::class,
            'decline_category' => DeclineCategory::class,
            'guard' => 'array',
            'total_cost_usd' => 'decimal:6',
        ];
    }
}
