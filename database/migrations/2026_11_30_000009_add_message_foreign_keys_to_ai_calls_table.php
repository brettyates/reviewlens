<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cost history outlives a conversation, so these null out instead of cascading.
        Schema::table('ai_calls', function (Blueprint $table) {
            $table->foreign('conversation_id')->references('id')->on('conversations')->nullOnDelete();
            $table->foreign('message_id')->references('id')->on('messages')->nullOnDelete();
            $table->index('message_id');
        });
    }

    public function down(): void
    {
        Schema::table('ai_calls', function (Blueprint $table) {
            $table->dropForeign(['conversation_id']);
            $table->dropForeign(['message_id']);
            $table->dropIndex(['message_id']);
        });
    }
};
