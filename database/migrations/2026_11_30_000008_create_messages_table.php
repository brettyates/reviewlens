<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            // pending until the answer job finishes; failed when a call errored.
            $table->string('status')->default('done');
            $table->text('content')->default('');
            $table->text('error')->nullable();
            $table->jsonb('cited_review_ids')->default('[]');
            $table->string('outcome')->nullable();
            $table->string('decline_category')->nullable();
            $table->jsonb('guard')->nullable();
            $table->decimal('total_cost_usd', 10, 6)->nullable();
            $table->timestampsTz();

            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
