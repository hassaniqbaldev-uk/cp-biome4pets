<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Pet;
use App\Models\Report;
use App\Models\Test;
use App\Services\CsvParserService;
use App\Support\ReportContent;
use App\Support\ReportGeneration;
use App\Support\RetestSummaryFacts;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Optional MANUAL overrides for the three retest overview figures (Diversity, Species
 * detected, Dysbiosis F:B) on BOTH sides. Filled → used everywhere the figure is consumed
 * on a retest, via the read-time effective overlay (Report::retestOverviewEffective) and
 * the getAttribute proxy (Seam B). Blank → computed exactly as today. First (non-retest)
 * tests are byte-for-byte unchanged. On the Teddy fixtures: species-only diversity is
 * 3.16 / 2.02 and the legacy all-rows figure is 3.48 / 2.62.
 */
class RetestManualOverviewTest extends TestCase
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
        Storage::fake('local');
    }

    private function fixture(string $name): string
    {
        return base_path("tests/fixtures/retest/{$name}");
    }

    private function makeTest(Pet $pet, Client $client, string $fixture, string $relative): Test
    {
        Storage::disk('local')->put($relative, file_get_contents($this->fixture($fixture)));
        $parsed = (new CsvParserService)->parse($this->fixture($fixture));

        return Test::create([
            'pet_id' => $pet->id, 'client_id' => $client->id,
            'order_id' => 'O'.uniqid(), 'sample_id' => 'S'.uniqid(), 'report_date' => '2026-01-01',
            'csv_path' => $relative, 'csv_data' => $parsed,
            'phylum_data' => $parsed['phylum_totals'],
            'diversity_score' => $parsed['diversity_score'],
            'species_richness' => $parsed['species_richness'],
            'dysbiosis_score' => $parsed['dysbiosis_score'],
            'microbiome_classification' => $parsed['microbiome_classification'],
        ]);
    }

    /** @return array{0: Pet, 1: Report, 2: Report} [pet, original, retest(frozen+linked)] */
    private function seedRetest(): array
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);
        $pet = Pet::create(['client_id' => $client->id, 'name' => 'Teddy']);
        $origTest = $this->makeTest($pet, $client, 'teddy_original_S9.csv', 'retest/o'.uniqid().'.csv');
        $reTest = $this->makeTest($pet, $client, 'teddy_retest_S12.csv', 'retest/r'.uniqid().'.csv');
        $original = ReportGeneration::createReportFromTest($origTest->fresh())->fresh();
        $retest = ReportGeneration::createReportFromTest($reTest->fresh())->fresh();

        $retest->update(['retest_of_report_id' => $original->id]);
        $retest->update(['retest_comparison' => ReportGeneration::retestComparisonFor($retest->fresh())]);

        return [$pet, $original, $retest->fresh()];
    }

    // ── First test (non-retest) is byte-for-byte unchanged ──────────────────

    public function test_first_test_scalars_are_unchanged_even_if_manual_columns_are_set(): void
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);
        $pet = Pet::create(['client_id' => $client->id, 'name' => 'Teddy']);
        $test = $this->makeTest($pet, $client, 'teddy_original_S9.csv', 'retest/o'.uniqid().'.csv');
        $report = ReportGeneration::createReportFromTest($test->fresh())->fresh();

        $this->assertFalse($report->isRetest());

        // Baseline proxied scalars (from the test).
        $this->assertEqualsWithDelta((float) $test->diversity_score, (float) $report->diversity_score, 0.0001);
        $this->assertSame((int) $test->species_richness, (int) $report->species_richness);
        $this->assertEqualsWithDelta((float) $test->dysbiosis_score, (float) $report->dysbiosis_score, 0.0001);

        // Even if the manual columns are (wrongly) populated, a NON-retest ignores them:
        // Seam B is gated on isRetest(), so first tests stay identical.
        $report->update([
            'retest_curr_diversity' => 9.999, 'retest_curr_species' => 999, 'retest_curr_dysbiosis' => 9.999,
            'retest_orig_diversity' => 1.111, 'retest_orig_species' => 11, 'retest_orig_dysbiosis' => 1.111,
        ]);
        $report = $report->fresh();

        $this->assertEqualsWithDelta((float) $test->diversity_score, (float) $report->diversity_score, 0.0001);
        $this->assertSame((int) $test->species_richness, (int) $report->species_richness);
        $this->assertEqualsWithDelta((float) $test->dysbiosis_score, (float) $report->dysbiosis_score, 0.0001);

        // And the effective overview for a non-retest is the (empty) frozen overview, untouched.
        $this->assertSame(['original' => [], 'retest' => []], $report->retestOverviewEffective());
    }

    // ── Retest, all six blank → identical to today ──────────────────────────

    public function test_retest_with_all_blank_matches_the_frozen_overview_and_proxied_scalars(): void
    {
        [, , $retest] = $this->seedRetest();

        $frozen = $retest->retest_comparison['overview'];
        $this->assertSame($frozen, $retest->retestOverviewEffective());

        // Proxied CURRENT scalars still resolve to this retest's own test (unchanged).
        $this->assertEqualsWithDelta(2.02, (float) $retest->diversity_score, 0.01);
        $this->assertSame((int) $retest->test->species_richness, (int) $retest->species_richness);
        $this->assertEqualsWithDelta((float) $retest->test->dysbiosis_score, (float) $retest->dysbiosis_score, 0.0001);
    }

    // ── Retest, manual values set → used on both sides, proxy + summary ──────

    public function test_retest_manual_values_apply_to_both_sides_proxy_and_summary(): void
    {
        [, , $retest] = $this->seedRetest();

        $retest->update([
            'retest_orig_diversity' => 7.777, 'retest_orig_species' => 111, 'retest_orig_dysbiosis' => 3.333,
            'retest_curr_diversity' => 8.888, 'retest_curr_species' => 222, 'retest_curr_dysbiosis' => 4.444,
        ]);
        $retest = $retest->fresh();

        // Effective overview shows the manual numbers on BOTH sides.
        $eff = $retest->retestOverviewEffective();
        $this->assertEqualsWithDelta(7.777, (float) $eff['original']['diversity'], 0.0001);
        $this->assertSame(111, (int) $eff['original']['species_richness']);
        $this->assertEqualsWithDelta(3.333, (float) $eff['original']['firmicutes_bacteroidetes_ratio'], 0.0001);
        $this->assertEqualsWithDelta(8.888, (float) $eff['retest']['diversity'], 0.0001);
        $this->assertSame(222, (int) $eff['retest']['species_richness']);
        $this->assertEqualsWithDelta(4.444, (float) $eff['retest']['firmicutes_bacteroidetes_ratio'], 0.0001);

        // Seam B: the CURRENT manual values flow through the proxied scalars (the always-on
        // Microbiome Overview reads these).
        $this->assertEqualsWithDelta(8.888, (float) $retest->diversity_score, 0.0001);
        $this->assertSame(222, (int) $retest->species_richness);
        $this->assertEqualsWithDelta(4.444, (float) $retest->dysbiosis_score, 0.0001);

        // Bands derive from the numbers shown, so number and band can't disagree: the band
        // for the manual current dysbiosis is exactly dysbiosisBand(4.444).
        $this->assertSame(
            ReportContent::dysbiosisBand(4.444)['label'],
            ReportContent::dysbiosisBand((float) $retest->dysbiosis_score)['label'],
        );

        // Summary facts pick up the manual numbers (effective overview feeds the facts).
        $facts = RetestSummaryFacts::build($retest)['facts'];
        $this->assertStringContainsString(ReportContent::num(7.777).' -> '.ReportContent::num(8.888), $facts);
        $this->assertStringContainsString(ReportContent::num(111).' -> '.ReportContent::num(222), $facts);
        $this->assertStringContainsString(ReportContent::num(3.333).' -> '.ReportContent::num(4.444), $facts);
    }

    public function test_blank_side_keeps_computed_value_while_the_other_side_is_overridden(): void
    {
        [, , $retest] = $this->seedRetest();
        $frozen = $retest->retest_comparison['overview'];

        // Override ONLY the current diversity; everything else stays computed.
        $retest->update(['retest_curr_diversity' => 5.5]);
        $eff = $retest->fresh()->retestOverviewEffective();

        $this->assertEqualsWithDelta(5.5, (float) $eff['retest']['diversity'], 0.0001);
        // Untouched figures equal the frozen computed values.
        $this->assertEqualsWithDelta((float) $frozen['original']['diversity'], (float) $eff['original']['diversity'], 0.0001);
        $this->assertSame($frozen['retest']['species_richness'], $eff['retest']['species_richness']);
        $this->assertSame($frozen['retest']['firmicutes_bacteroidetes_ratio'], $eff['retest']['firmicutes_bacteroidetes_ratio']);
    }

    // ── Manual diversity wins over the legacy_diversity method ───────────────

    public function test_manual_diversity_beats_legacy_diversity(): void
    {
        [, , $retest] = $this->seedRetest();

        // Turn legacy ON (current diversity would otherwise be the all-rows 2.62) AND set a
        // manual current diversity. Manual must win in BOTH seams.
        $retest->update(['legacy_diversity' => true, 'retest_curr_diversity' => 6.6]);
        // Re-freeze so the frozen overview reflects the legacy figure (as a real save would).
        $retest->update(['retest_comparison' => ReportGeneration::retestComparisonFor($retest->fresh())]);
        $retest = $retest->fresh();

        // Sanity: the frozen (computed) current diversity is the legacy 2.62, not the manual.
        $this->assertEqualsWithDelta(2.62, (float) $retest->retest_comparison['overview']['retest']['diversity'], 0.01);

        // Effective overlay → manual wins.
        $this->assertEqualsWithDelta(6.6, (float) $retest->retestOverviewEffective()['retest']['diversity'], 0.0001);
        // Seam B proxy (above the legacy branch) → manual wins over the legacy figure too.
        $this->assertEqualsWithDelta(6.6, (float) $retest->diversity_score, 0.0001);
    }
}
