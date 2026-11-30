<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional MANUAL overrides for the three retest overview figures — Diversity (Shannon),
 * Species detected, and Dysbiosis (F:B ratio) — for BOTH the original (previous) side and
 * the current (retest) side. When a column is filled, that manual value is used everywhere
 * the figure is consumed on a retest (the Retest Progress card, the always-on Microbiome
 * Overview current side, and the AI summary facts); when blank, the figure computes exactly
 * as it does now from the CSVs.
 *
 * Retest-only by use: the admin fields show only on a retest, the read-time overlay is
 * gated on isRetest(), and every column is additive + nullable, so existing rows and all
 * first (non-retest) tests are byte-for-byte unchanged (defaults null). 3 dp matches the
 * manual report figures. RetestComparison::build() stays pure (CSV only) — these never
 * feed into it; they are overlaid at read time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            // Original (previous test) side.
            $table->decimal('retest_orig_diversity', 8, 3)->nullable()->after('retest_owner_health_update');
            $table->unsignedInteger('retest_orig_species')->nullable()->after('retest_orig_diversity');
            $table->decimal('retest_orig_dysbiosis', 8, 3)->nullable()->after('retest_orig_species');

            // Current (this retest) side.
            $table->decimal('retest_curr_diversity', 8, 3)->nullable()->after('retest_orig_dysbiosis');
            $table->unsignedInteger('retest_curr_species')->nullable()->after('retest_curr_diversity');
            $table->decimal('retest_curr_dysbiosis', 8, 3)->nullable()->after('retest_curr_species');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropColumn([
                'retest_orig_diversity', 'retest_orig_species', 'retest_orig_dysbiosis',
                'retest_curr_diversity', 'retest_curr_species', 'retest_curr_dysbiosis',
            ]);
        });
    }
};
