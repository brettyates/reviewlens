<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->smallInteger('rating');
            $table->text('title')->nullable();
            $table->text('body');
            $table->string('author_display')->nullable();
            $table->timestampTz('published_at');
            $table->string('language', 16)->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestamps();

            $table->unique(['subject_id', 'external_id']);
            $table->index(['subject_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
