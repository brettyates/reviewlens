<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('themes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingestion_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('label');
            $table->text('summary');
            $table->unsignedInteger('review_count');
            $table->jsonb('review_ids');
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->index(['subject_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('themes');
    }
};
