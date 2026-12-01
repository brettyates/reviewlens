<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reviewer nicknames are personal data nothing uses, so they're no longer stored. Dropping
 * the column also clears every nickname already saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropColumn('author_display');
        });
    }

    public function down(): void
    {
        // Comes back empty: the dropped nicknames are gone for good.
        Schema::table('reviews', function (Blueprint $table) {
            $table->string('author_display')->nullable()->after('body');
        });
    }
};
