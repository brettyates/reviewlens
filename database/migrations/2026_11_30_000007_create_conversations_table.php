<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            // The public, shareable identifier; the numeric ID never reaches a URL.
            $table->uuid('uuid')->unique();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->timestampsTz();

            $table->index(['subject_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
