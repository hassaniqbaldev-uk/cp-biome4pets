<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Biome Balance is a PET-level property (a pet either is or isn't a Biome Balance
 * package customer), INDEPENDENT of the per-report "No commerce (plan only)" pricing
 * toggle (reports.hide_commerce). The "Your Biome Balance Programme" reassurance box
 * and the bb_excluded "add-on" labels now key off pets.biome_balance; hide_commerce
 * only hides prices/subscribe. Default false, so every existing pet is unchanged.
 *
 * Backfill untangles the two, which were previously conflated through hide_commerce
 * (retests used to default hide_commerce = true purely to hide pricing — that default
 * is now removed):
 *   a. any pet with a NON-retest report that had hide_commerce = true was a genuine
 *      Biome Balance customer -> mark the pet biome_balance; then
 *   b. clear hide_commerce on existing RETESTS whose pet is NOT biome_balance, so a
 *      standard retest shows prices again and never the BB box. A BB pet's retest
 *      keeps hide_commerce (it is a genuine no-commerce programme report).
 * Additive + idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->boolean('biome_balance')->default(false)->after('is_large_breed');
        });

        // 7a: existing genuine BB customers — a pet with a NON-retest report flagged
        // hide_commerce (retest_of_report_id IS NULL => first test / non-retest).
        $bbPetIds = DB::table('reports')
            ->whereNull('retest_of_report_id')
            ->where('hide_commerce', true)
            ->whereNotNull('pet_id')
            ->distinct()
            ->pluck('pet_id');

        if ($bbPetIds->isNotEmpty()) {
            DB::table('pets')->whereIn('id', $bbPetIds)->update(['biome_balance' => true]);
        }

        // 7b: standard retests kept hide_commerce only to hide pricing. Clear it on any
        // retest whose pet is NOT a BB customer (including a retest with no pet), so
        // prices return and the BB box never shows. Retests of BB pets keep it.
        DB::table('reports')
            ->whereNotNull('retest_of_report_id')
            ->where('hide_commerce', true)
            ->where(function ($query) use ($bbPetIds) {
                $query->whereNull('pet_id')->orWhereNotIn('pet_id', $bbPetIds);
            })
            ->update(['hide_commerce' => false]);
    }

    public function down(): void
    {
        Schema::table('pets', function (Blueprint $table) {
            $table->dropColumn('biome_balance');
        });
    }
};
