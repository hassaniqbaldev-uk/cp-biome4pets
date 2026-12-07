<?php

namespace Tests\Feature;

use App\Filament\Resources\ReportResource\Pages\EditReport;
use App\Models\Client;
use App\Models\Pet;
use App\Models\Report;
use App\Models\Test;
use App\Models\User;
use App\Services\OpenAiService;
use App\Support\ReportGeneration;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 1 reliability: (a) a plain Save never triggers an AI call, and (b) a finalised
 * (ai_locked) report's AI text is NOT overwritten by a regenerate unless force-override
 * is explicitly passed. Together these are the fix for the reported issue — regenerating
 * to correct a pet name also rewrote the clinical interpretations and diet.
 */
class AiLockAndDeterminismTest extends TestCase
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
        config(['services.openai.api_key' => 'sk-test', 'services.openai.model' => 'gpt-4o']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'a'.uniqid().'@e.com', 'password' => bcrypt('x')]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** A fake that returns known, non-empty AI content on every call. */
    private function contentAi(): OpenAiService
    {
        return new class extends OpenAiService
        {
            public function generateReportInterpretations(array $p, float $d, array $c = [], array $x = [], ?int $r = null): array
            {
                return [
                    'summary' => 'FRESH-SUMMARY', 'goal' => 'G.', 'bacteroidetes_interpretation' => 'B.',
                    'firmicutes_interpretation' => 'F.', 'fusobacteria_interpretation' => 'Fu.',
                    'proteobacteria_interpretation' => 'P.', 'diversity_interpretation' => 'D.',
                    'vet_summary' => 'V.', 'recommended_actions' => 'A.',
                ];
            }

            public function generateDietGuidance(array $p, float $d, array $c = [], array $x = [], ?int $r = null): array
            {
                return ['include' => 'Inc.', 'avoid' => 'Avo.', 'bone_broth_flavour' => 'chicken'];
            }
        };
    }

    /** A fake that THROWS on every generation call — binding it proves zero AI calls. */
    private function throwingAi(): OpenAiService
    {
        return new class extends OpenAiService
        {
            public function generateReportInterpretations(array $p, float $d, array $c = [], array $x = [], ?int $r = null): array
            {
                throw new \RuntimeException('AI must not be called on a plain Save.');
            }

            public function generateDietGuidance(array $p, float $d, array $c = [], array $x = [], ?int $r = null): array
            {
                throw new \RuntimeException('AI must not be called on a plain Save.');
            }

            public function generateRetestSummary(Report $report, ?int $reportId = null): array
            {
                throw new \RuntimeException('AI must not be called on a plain Save.');
            }
        };
    }

    private function seedReport(): Report
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);
        $pet = Pet::create(['client_id' => $client->id, 'name' => 'Asiak', 'breed' => 'Labrador', 'diet' => 'Kibble', 'sex' => 'female']);
        $test = Test::create([
            'pet_id' => $pet->id, 'client_id' => $client->id, 'order_id' => 'O'.uniqid(), 'sample_id' => 'S'.uniqid(),
            'report_date' => '2026-06-17', 'phylum_data' => ['Firmicutes' => 45, 'Proteobacteria' => 20],
            'diversity_score' => 2.4, 'species_richness' => 500, 'dysbiosis_score' => 0.4,
            'microbiome_classification' => 'Imbalanced', 'csv_data' => ['phylum_totals' => ['Firmicutes' => 45]],
        ]);

        return ReportGeneration::createReportFromTest($test->fresh())->fresh();
    }

    public function test_plain_save_triggers_no_ai_call(): void
    {
        // Seed with a content fake so the report has clinical text to begin with.
        $this->app->instance(OpenAiService::class, $this->contentAi());
        $report = $this->seedReport();
        $this->assertSame('FRESH-SUMMARY', $report->ai_summary);

        // Now swap in a fake that throws if ANY generation call is made.
        $this->app->instance(OpenAiService::class, $this->throwingAi());

        // Correct the pet name and Save. If Save touched the AI, the throwing fake would
        // raise and this call would fail.
        $report->pet->update(['name' => 'Audrey']);
        Livewire::test(EditReport::class, ['record' => $report->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $report->fresh();
        // Deterministic save work happened (name synced) and the AI text is untouched.
        $this->assertSame('Audrey', $fresh->pet_snapshot['name']);
        $this->assertSame('FRESH-SUMMARY', $fresh->ai_summary);
    }

    public function test_regenerate_respects_ai_lock_unless_forced(): void
    {
        $this->app->instance(OpenAiService::class, $this->contentAi());
        $report = $this->seedReport();

        // Give it a distinct sentinel, then finalise (lock) it.
        $report->update(['ai_summary' => 'ORIGINAL-SUMMARY', 'ai_locked' => true]);

        // Without force: the locked report's AI text is left exactly as issued.
        $result = ReportGeneration::regenerateReport($report->fresh());
        $this->assertFalse($result['ok']);
        $this->assertSame('locked', $result['reason']);
        $this->assertSame('ORIGINAL-SUMMARY', $report->fresh()->ai_summary);

        // With force: the AI text is regenerated.
        $result = ReportGeneration::regenerateReport($report->fresh(), true);
        $this->assertTrue($result['ok']);
        $this->assertSame('FRESH-SUMMARY', $report->fresh()->ai_summary);
    }

    public function test_regenerate_does_not_blank_a_field_when_fresh_value_is_empty(): void
    {
        // Seed with content, then regenerate with a fake whose diet call returns EMPTY
        // while interpretations succeed: the good diet boxes must survive.
        $this->app->instance(OpenAiService::class, $this->contentAi());
        $report = $this->seedReport();
        $this->assertSame('Inc.', $report->ai_diet_include);

        $this->app->instance(OpenAiService::class, new class extends OpenAiService
        {
            public function generateReportInterpretations(array $p, float $d, array $c = [], array $x = [], ?int $r = null): array
            {
                return [
                    'summary' => 'NEW-SUMMARY', 'goal' => 'G2.', 'bacteroidetes_interpretation' => 'B2.',
                    'firmicutes_interpretation' => 'F2.', 'fusobacteria_interpretation' => 'Fu2.',
                    'proteobacteria_interpretation' => 'P2.', 'diversity_interpretation' => 'D2.',
                    'vet_summary' => 'V2.', 'recommended_actions' => 'A2.',
                ];
            }

            public function generateDietGuidance(array $p, float $d, array $c = [], array $x = [], ?int $r = null): array
            {
                return ['include' => '', 'avoid' => '', 'bone_broth_flavour' => 'either'];
            }
        });

        $result = ReportGeneration::regenerateReport($report->fresh());
        $this->assertTrue($result['ok']);

        $fresh = $report->fresh();
        $this->assertSame('NEW-SUMMARY', $fresh->ai_summary);          // interpretation updated
        $this->assertSame('Inc.', $fresh->ai_diet_include);            // empty diet did NOT blank it
        $this->assertSame('Avo.', $fresh->ai_diet_avoid);
    }
}
