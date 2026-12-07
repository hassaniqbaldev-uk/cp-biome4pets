<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers whether a bulk Regenerate run was started with the force-override ticked,
 * so a resumed run keeps including/overwriting finalised (ai_locked) reports instead of
 * skipping them. Regenerate-only; send runs leave it false.
 *
 * COLUMN ADD ONLY — default false. No existing run row is read or rewritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bulk_regenerate_runs', function (Blueprint $table) {
            $table->boolean('force_locked')->default(false)->after('channel');
        });
    }

    public function down(): void
    {
        Schema::table('bulk_regenerate_runs', function (Blueprint $table) {
            $table->dropColumn('force_locked');
        });
    }
};
