<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 finalise flag: reports.ai_locked. When true, a Regenerate (or the admin
 * "Generate AI" action) must NOT overwrite the report's AI text — only an explicit
 * force-override may. Set automatically when a report is marked reviewed or published.
 *
 * COLUMN ADD ONLY — NOT NULL with a safe default of false. No existing report row is
 * read, rewritten or backfilled: every existing report keeps ai_locked = false and so
 * behaves exactly as before until it is next finalised.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->boolean('ai_locked')->default(false)->after('legacy_diversity');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropColumn('ai_locked');
        });
    }
};
