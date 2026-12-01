<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Pet;
use App\Models\Plan;
use App\Models\Report;
use App\Models\Test;
use App\Services\CsvParserService;
use App\Services\OpenAiService;
use App\Support\ReportGeneration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The retest "What we recommend next" block names the plan DETERMINISTICALLY from the live
 * plan at render time (Report::retestRecommendedPlanSentence), so it is always correct for
 * BOTH a rule-driven plan override and a manual plan change, with no regeneration. The AI's
 * "recommend" prose is plan-agnostic and the deterministic sentence is never stored into
 * retest_summary.recommend (so re-render can't duplicate it). Separately, all AI
 * client-facing copy has em/en dashes normalised at store time (AiText::plainDashes).
 * First (non-retest) reports show no plan sentence and no retest summary.
 */
class RetestRecommendPlanSentenceTest extends TestCase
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
        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\PlanSeeder', '--force' => true]);
        Storage::fake('local');
    }

    /** Stub ONLY the HTTP layer so the real request/parse/dash-strip runs. */
    private function stubHttp(string $rawResponse): OpenAiService
    {
        return new class($rawResponse) extends OpenAiService
        {
            public function __construct(private string $raw)
            {
            }

            protected function requestChatCompletion(string $apiKey, string $payload): string|false
            {
                return $this->raw === '__FALSE__' ? false : $this->raw;
            }
        };
    }

    private function okEnvelope(string $content): string
    {
        return json_encode(['choices' => [['message' => ['content' => $content]]]]);
    }

    private function makeTest(Pet $pet, Client $client, string $fixture, string $relative): Test
    {
        Storage::disk('local')->put($relative, file_get_contents(base_path("tests/fixtures/retest/{$fixture}")));
        $parsed = (new CsvParserService)->parse(base_path("tests/fixtures/retest/{$fixture}"));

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

    /** @return array{0: Report, 1: Report} [original, linked+frozen retest] */
    private function seedLinkedRetest(): array
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);
        $pet = Pet::create(['client_id' => $client->id, 'name' => 'Teddy']);
        $origTest = $this->makeTest($pet, $client, 'teddy_original_S9.csv', 'retest/o'.uniqid().'.csv');
        $reTest = $this->makeTest($pet, $client, 'teddy_retest_S12.csv', 'retest/r'.uniqid().'.csv');
        $original = ReportGeneration::createReportFromTest($origTest->fresh())->fresh();
        $retest = ReportGeneration::createReportFromTest($reTest->fresh())->fresh();

        $retest->update(['retest_of_report_id' => $original->id]);
        $retest->update(ReportGeneration::retestFreezePayload($retest->fresh()));

        return [$original->fresh(), $retest->fresh()];
    }

    private function renderWeb(Report $report): string
    {
        return view('report.show', ['report' => $report->fresh()->load([
            'client', 'pet.client', 'test', 'plan', 'catalogProducts', 'steps.products.catalogProduct', 'retestOf.test',
        ])])->render();
    }

    private function renderPdf(Report $report): string
    {
        return view('report.pdf', ['report' => $report->fresh()->load([
            'client', 'pet.client', 'test', 'plan', 'catalogProducts', 'steps.products.catalogProduct', 'retestOf.test',
        ])])->render();
    }

    // ── 1. Auto override: the sentence names the rule-selected plan ───────────

    public function test_auto_override_recommend_block_names_the_selected_plan_and_does_not_store_the_sentence(): void
    {
        [, $retest] = $this->seedLinkedRetest();

        // Plan-agnostic prose as the AI now produces it (no plan named).
        $retest->update(['retest_summary' => [
            'conclusion' => 'Teddy is making steady progress.',
            'started' => 'At the first test things were imbalanced.',
            'improved' => 'Several measures moved in a good direction.',
            'attention' => 'A few areas still need work.',
            'meaning' => 'The gut is more settled than before.',
            'recommend' => 'Keep following the programme and stay in touch with the team.',
        ]]);

        // The REAL retest rules fire on the Teddy fixtures (FMT retest) and select a plan.
        $override = ReportGeneration::applyRetestPlanOverride($retest->fresh());
        $this->assertNotNull($override, 'the FMT retest rule should fire on the Teddy fixtures');

        $retest = $retest->fresh();
        $planName = $retest->plan->name;
        $expected = "Based on this retest, we recommend the {$planName} plan.";

        // Accessor composes the live sentence.
        $this->assertSame($expected, $retest->retestRecommendedPlanSentence());

        // Rendered in BOTH views (plan names contain "&", which Blade HTML-escapes).
        $this->assertStringContainsString(e($expected), $this->renderWeb($retest));
        $this->assertStringContainsString(e($expected), $this->renderPdf($retest));

        // The deterministic sentence is NOT stored in the editable recommend field,
        // and the stored prose does not name the plan (no duplication on re-render).
        $stored = $retest->retest_summary['recommend'];
        $this->assertStringNotContainsString($expected, $stored);
        $this->assertStringNotContainsString($planName, $stored);
    }

    // ── 2. Manual plan change: the sentence tracks the new plan, no regen ─────

    public function test_manual_plan_change_updates_the_sentence_without_regeneration_or_duplication(): void
    {
        [, $retest] = $this->seedLinkedRetest();
        $prose = 'Keep following the programme and stay in touch with the team.';
        $retest->update(['retest_summary' => [
            'conclusion' => 'c', 'started' => 's', 'improved' => 'i',
            'attention' => 'a', 'meaning' => 'm', 'recommend' => $prose,
        ]]);

        $planA = Plan::where('key', 'maintain-protect')->firstOrFail();
        $planB = Plan::where('key', 'reset-recover')->firstOrFail();

        // Admin picks plan A by hand.
        $retest->update(['plan_id' => $planA->id]);
        $this->assertSame(
            "Based on this retest, we recommend the {$planA->name} plan.",
            $retest->fresh()->retestRecommendedPlanSentence(),
        );
        $this->assertStringContainsString(e($planA->name), $this->renderWeb($retest));

        // Admin later switches to plan B — NO regeneration of the summary.
        $retest->update(['plan_id' => $planB->id]);
        $retest = $retest->fresh();

        $this->assertSame(
            "Based on this retest, we recommend the {$planB->name} plan.",
            $retest->retestRecommendedPlanSentence(),
        );
        $web = $this->renderWeb($retest);
        $this->assertStringContainsString(e($planB->name), $web);
        $this->assertStringNotContainsString(e($planA->name), $web);

        // The stored prose is untouched by the plan change (no regeneration, no duplication).
        $this->assertSame($prose, $retest->retest_summary['recommend']);
    }

    // ── 3. Em-dash strip at store time (real generator paths) ────────────────

    public function test_retest_summary_strips_em_and_en_dashes_at_store_time(): void
    {
        config(['services.openai.api_key' => 'sk-test']);
        [, $retest] = $this->seedLinkedRetest();

        $content = json_encode([
            'conclusion' => 'Teddy is better — a clear improvement.',
            'started' => 'Imbalanced at first.',
            'improved' => 'Firmicutes rose.',
            'attention' => 'Review over 3–4 weeks.',
            'meaning' => 'More settled – day to day.',
            'recommend' => 'Keep going, work with the team.',
        ]);
        $result = $this->stubHttp($this->okEnvelope($content))->generateRetestSummary($retest);

        foreach ($result as $value) {
            $this->assertStringNotContainsString("\u{2014}", $value);
            $this->assertStringNotContainsString("\u{2013}", $value);
        }
        $this->assertStringContainsString('Teddy is better, a clear improvement.', $result['conclusion']);
        $this->assertStringContainsString('over 3 to 4 weeks', $result['attention']);
    }

    public function test_diet_guidance_strips_dashes_at_store_time(): void
    {
        // Diet guidance goes through the stubbable requestChatCompletion seam (as the retest
        // summary does). Interpretations use an inline file_get_contents request that can't be
        // HTTP-stubbed the same way, but they apply the SAME AiText::plainDashes call on their
        // returned array — proven by AiTextTest (incl. arrays and the multiline
        // recommended_actions field).
        config(['services.openai.api_key' => 'sk-test']);

        $diet = json_encode([
            'include' => 'Pumpkin — gentle fibre.',
            'avoid' => 'Rich treats – for now, then 2–3 small portions.',
            'bone_broth_flavour' => 'either',
        ]);
        $d = $this->stubHttp($this->okEnvelope($diet))
            ->generateDietGuidance(['Bacteroidetes' => 50.0, 'Firmicutes' => 50.0], 3.0);

        $this->assertStringNotContainsString("\u{2014}", $d['include']);
        $this->assertStringNotContainsString("\u{2013}", $d['avoid']);
        $this->assertStringContainsString('Pumpkin, gentle fibre.', $d['include']);
        $this->assertStringContainsString('2 to 3 small portions', $d['avoid']);
        // The enum value is never touched.
        $this->assertSame('either', $d['bone_broth_flavour']);
    }

    // ── 4. First test (non-retest) is unaffected ─────────────────────────────

    public function test_first_test_has_no_plan_sentence_and_no_retest_summary(): void
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);
        $pet = Pet::create(['client_id' => $client->id, 'name' => 'Teddy']);
        $test = $this->makeTest($pet, $client, 'teddy_original_S9.csv', 'retest/o'.uniqid().'.csv');
        $report = ReportGeneration::createReportFromTest($test->fresh())->fresh();

        // Attach a plan to prove the sentence is gated on isRetest(), not on having a plan.
        $report->update(['plan_id' => Plan::where('key', 'maintain-protect')->firstOrFail()->id]);

        $this->assertFalse($report->isRetest());
        $this->assertSame('', $report->fresh()->retestRecommendedPlanSentence());

        $web = $this->renderWeb($report);
        $this->assertStringNotContainsString('What we recommend next', $web);
        $this->assertStringNotContainsString('Based on this retest', $web);
        $this->assertNull($report->fresh()->retest_summary);
    }
}
