<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Pet;
use App\Models\Plan;
use App\Models\Report;
use App\Models\ReportStep;
use App\Models\Test;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Biome Balance is a PET-level flag (pets.biome_balance) that shows the "Your Biome Balance
 * Programme" reassurance box and drives the bb_excluded "add-on" labels. It is INDEPENDENT
 * of the per-report "No commerce (plan only)" toggle (hide_commerce), which only hides
 * prices/subscribe. Retests touch neither flag. The migration backfills existing data so the
 * two previously-conflated behaviours are untangled.
 */
class BiomeBalanceFlagTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
            ],
        ]);
        config(['services.openai.api_key' => '', 'services.openai.model' => 'gpt-4o']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);
    }

    /**
     * A published report with a one-step plan + an available subscription snapshot, so the
     * plan section + commerce render. $biomeBalance sets the pet flag; $hideCommerce the
     * per-report pricing toggle; $retestOf links it as a retest.
     */
    private function makeReport(bool $biomeBalance = false, bool $hideCommerce = false, ?int $retestOf = null): Report
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);
        $pet = Pet::create(['client_id' => $client->id, 'name' => 'Lola', 'biome_balance' => $biomeBalance]);
        $test = Test::create([
            'pet_id' => $pet->id, 'client_id' => $client->id, 'order_id' => 'O'.uniqid(), 'sample_id' => 'S'.uniqid(),
            'report_date' => '2026-06-17', 'phylum_data' => ['Firmicutes' => 40], 'diversity_score' => 2.4,
            'csv_data' => ['phylum_totals' => []],
        ]);
        $plan = Plan::create([
            'key' => 'reset-'.uniqid(), 'name' => 'Reset & Recover', 'enabled' => true,
            'subscription_available' => true, 'subscription_url' => 'https://loop.test/x', 'subscription_price' => '£29.75 / month',
        ]);
        $report = Report::create([
            'client_id' => $client->id, 'pet_id' => $pet->id, 'test_id' => $test->id, 'plan_id' => $plan->id,
            'status' => 'published', 'pet_snapshot' => ['name' => 'Lola'], 'plan_intro' => 'Restores balance.',
            'hide_commerce' => $hideCommerce, 'retest_of_report_id' => $retestOf,
            'subscription_snapshot' => [
                'available' => true, 'price' => '£29.75 / month', 'url' => 'https://loop.test/x', 'includes' => [],
            ],
        ]);
        $step = ReportStep::create(['report_id' => $report->id, 'title' => 'Step 1', 'type' => 'product', 'stage_label' => 'Phase 1', 'position' => 0]);
        $amr = \App\Models\CatalogProduct::create(['name' => 'PetBiome AMR', 'price' => 35, 'is_active' => true]);
        $step->products()->create(['catalog_product_id' => $amr->id, 'duration' => '3 months', 'inclusion' => 'included', 'position' => 0]);

        return $report->fresh();
    }

    private function web(Report $r): string
    {
        return $this->get('/report/'.$r->public_token)->assertOk()->getContent();
    }

    // ── Rendering: box + commerce are independent ────────────────────────────

    public function test_biome_balance_pet_shows_the_box(): void
    {
        $web = $this->web($this->makeReport(biomeBalance: true));
        $this->assertStringContainsString('Your Biome Balance Programme', $web);
        $this->assertStringContainsString('already included in your package', $web);
    }

    public function test_no_commerce_report_with_non_bb_pet_has_no_box_and_hides_commerce(): void
    {
        $web = $this->web($this->makeReport(biomeBalance: false, hideCommerce: true));

        // No Biome Balance message (pet isn't a BB customer).
        $this->assertStringNotContainsString('Your Biome Balance Programme', $web);
        // Prices + subscribe hidden by hide_commerce.
        $this->assertStringNotContainsString('£29.75 / month', $web);
        $this->assertStringNotContainsString('Subscribe to plan', $web);
        $this->assertStringNotContainsString('Ready to get started?', $web);
    }

    public function test_standard_retest_shows_prices_and_no_box(): void
    {
        // A standard retest: pet not BB, and (after the removed default) hide_commerce false.
        $original = $this->makeReport();
        $retest = $this->makeReport(biomeBalance: false, hideCommerce: false, retestOf: $original->id);

        $web = $this->web($retest);
        $this->assertStringNotContainsString('Your Biome Balance Programme', $web);
        $this->assertStringContainsString('£29.75 / month', $web);
        $this->assertStringContainsString('Subscribe to plan', $web);
    }

    public function test_standard_first_test_unchanged(): void
    {
        $web = $this->web($this->makeReport());
        $this->assertStringNotContainsString('Your Biome Balance Programme', $web);
        $this->assertStringContainsString('£29.75 / month', $web);
        $this->assertStringContainsString('Subscribe to plan', $web);
    }

    // ── Backfill (migration up()) ────────────────────────────────────────────

    public function test_backfill_untangles_biome_balance_from_hide_commerce(): void
    {
        // Undo ONLY the biome_balance migration so we can seed the pre-migration state,
        // then re-apply it and assert the backfill (steps 7a + 7b). Done surgically
        // (drop the column + forget its migrations-table row) rather than
        // migrate:rollback --step N, so it is independent of how many LATER migrations
        // exist — the next migrate re-runs just this one (and its backfill).
        Schema::table('pets', fn (Blueprint $table) => $table->dropColumn('biome_balance'));
        DB::table('migrations')->where('migration', '2026_12_02_000000_add_biome_balance_to_pets_table')->delete();

        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);

        // petBB: a genuine BB customer — a NON-retest report with hide_commerce = true, plus
        // a retest (also hide_commerce) that must KEEP it.
        $petBB = Pet::create(['client_id' => $client->id, 'name' => 'BB']);
        $firstBB = $this->bareReport($client, $petBB, hideCommerce: true, retestOf: null);
        $retestBB = $this->bareReport($client, $petBB, hideCommerce: true, retestOf: $firstBB->id);

        // petStd: a standard customer — a retest that had hide_commerce defaulted on, but NO
        // non-retest hide_commerce report. The retest must get hide_commerce cleared.
        $petStd = Pet::create(['client_id' => $client->id, 'name' => 'Std']);
        $firstStd = $this->bareReport($client, $petStd, hideCommerce: false, retestOf: null);
        $retestStd = $this->bareReport($client, $petStd, hideCommerce: true, retestOf: $firstStd->id);

        Artisan::call('migrate', ['--force' => true]);

        // 7a: petBB marked BB (had a non-retest hide_commerce report); petStd NOT.
        $this->assertTrue((bool) $petBB->fresh()->biome_balance);
        $this->assertFalse((bool) $petStd->fresh()->biome_balance);

        // 7b: the standard retest had hide_commerce cleared …
        $this->assertFalse((bool) $retestStd->fresh()->hide_commerce);
        // … while the BB pet's retest KEEPS it, and the first BB report is untouched.
        $this->assertTrue((bool) $retestBB->fresh()->hide_commerce);
        $this->assertTrue((bool) $firstBB->fresh()->hide_commerce);
    }

    /** A minimal report row (no plan/steps needed) for backfill seeding. */
    private function bareReport(Client $client, Pet $pet, bool $hideCommerce, ?int $retestOf): Report
    {
        $test = Test::create([
            'pet_id' => $pet->id, 'client_id' => $client->id, 'order_id' => 'O'.uniqid(), 'sample_id' => 'S'.uniqid(),
            'report_date' => '2026-06-17',
        ]);

        return Report::create([
            'client_id' => $client->id, 'pet_id' => $pet->id, 'test_id' => $test->id, 'status' => 'draft',
            'hide_commerce' => $hideCommerce, 'retest_of_report_id' => $retestOf,
        ]);
    }
}
