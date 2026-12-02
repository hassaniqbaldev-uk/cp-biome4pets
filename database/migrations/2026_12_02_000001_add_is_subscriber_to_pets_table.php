<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Subscriber (on a plan)" is a PET-level property — a manual staff flag that marks a
 * pet whose owner is already on a subscription. It mirrors pets.biome_balance (a
 * plain boolean flag) and is INDEPENDENT of it.
 *
 * It drives the retest messaging: a subscriber (who is NOT a Biome Balance pet) on a
 * retest is not pushed to subscribe again — instead, when the retest recommends a
 * different plan, they see an "upgrade" prompt; when the plan is unchanged, nothing.
 *
 * NO backfill: there is no reliable existing signal for who is currently subscribed
 * (subscription_snapshot records what a report OFFERED, not what a customer BOUGHT;
 * Loop/Shopify hold the truth and the portal has no sync). Default false, so every
 * existing pet is unchanged until staff set it. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->boolean('is_subscriber')->default(false)->after('biome_balance');
        });
    }

    public function down(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->dropColumn('is_subscriber');
        });
    }
};
