<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_calls', function (Blueprint $table) {
            $table->id();
            $table->string('purpose');
            // Cost history outlives the subject, so these null out instead of cascading.
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ingestion_id')->nullable()->constrained()->nullOnDelete();
            // Phase 3 adds the conversations and messages tables and these foreign keys.
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->unsignedBigInteger('message_id')->nullable();
            $table->string('model');
            $table->string('model_used')->nullable();
            $table->string('prompt_version');
            $table->string('effort')->nullable();
            $table->unsignedInteger('max_tokens');
            $table->jsonb('request_messages');
            $table->jsonb('response_content')->nullable();
            $table->string('stop_reason')->nullable();
            $table->jsonb('stop_details')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('cache_creation_input_tokens')->default(0);
            $table->unsignedInteger('cache_read_input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 10, 6)->nullable();
            $table->jsonb('rates')->nullable();
            $table->unsignedInteger('latency_ms');
            $table->string('anthropic_request_id')->nullable();
            $table->string('status');
            $table->text('error')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index('purpose');
            $table->index('created_at');
            $table->index('subject_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_calls');
    }
};
