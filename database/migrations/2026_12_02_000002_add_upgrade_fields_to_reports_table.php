<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pending-subscription-upgrade state on a report. A subscriber on a retest whose
 * recommended plan has changed can request an upgrade from the public report; staff
 * then action it manually in Loop.
 *
 *   - upgrade_requested_at  — set once when the customer clicks "Request this
 *                             upgrade". Null => not requested. The idempotency key:
 *                             the request handler only acts when this is null, so a
 *                             double-click is a no-op (no second admin notification).
 *   - upgrade_actioned_at   — stamped when an admin marks the upgrade done. "Pending"
 *                             = requested AND not actioned. Kept (not nulled) so the
 *                             record is an audit trail.
 *   - upgrade_target_plan_id — the plan recommended at request time (captured from
 *                             plan_id), so staff see which plan to move the customer
 *                             to even if the report's plan later changes.
 *
 * All nullable, default null — every existing report is unchanged. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->timestamp('upgrade_requested_at')->nullable()->after('legacy_diversity');
            $table->timestamp('upgrade_actioned_at')->nullable()->after('upgrade_requested_at');
            $table->foreignId('upgrade_target_plan_id')->nullable()->after('upgrade_actioned_at')
                ->constrained('plans')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('upgrade_target_plan_id');
            $table->dropColumn(['upgrade_requested_at', 'upgrade_actioned_at']);
        });
    }
};
