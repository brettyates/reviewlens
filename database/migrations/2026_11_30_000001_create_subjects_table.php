<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('external_id');
            // Not null, so the unique index below also holds in Postgres.
            $table->string('locale');
            $table->string('kind');
            $table->string('name');
            $table->text('icon_url')->nullable();
            $table->decimal('average_rating', 5, 4)->nullable();
            $table->unsignedBigInteger('rating_count')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('last_ingested_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'external_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
