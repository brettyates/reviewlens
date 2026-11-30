<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ingestions', function (Blueprint $table) {
            // Null until the ingestion succeeds and theme extraction is queued.
            $table->string('themes_status')->nullable()->after('error');
            $table->text('themes_error')->nullable()->after('themes_status');
        });
    }

    public function down(): void
    {
        Schema::table('ingestions', function (Blueprint $table) {
            $table->dropColumn(['themes_status', 'themes_error']);
        });
    }
};
