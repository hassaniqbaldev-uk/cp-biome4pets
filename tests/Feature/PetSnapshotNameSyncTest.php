<?php

namespace Tests\Feature;

use App\Filament\Resources\ReportResource\Pages\EditReport;
use App\Models\Client;
use App\Models\Pet;
use App\Models\Report;
use App\Models\Test;
use App\Models\User;
use App\Support\ReportGeneration;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A corrected pet NAME must reach the report heading on a plain Save, without a full
 * regenerate. pet_snapshot is otherwise frozen as-generated, so before this fix a typo
 * fixed on the live Pet (e.g. "Asiak" → "Audrey" on report 6223) never showed until the
 * report was regenerated. EditReport::afterSave now re-syncs pet_snapshot['name'] from the
 * live Pet on every save (name only — all other frozen fields are left untouched) and is
 * NOT gated to retests. CreateReport already builds the snapshot from the live pet, so it
 * is correct at creation and needs no change.
 */
class PetSnapshotNameSyncTest extends TestCase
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
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'a'.uniqid().'@e.com', 'password' => bcrypt('x')]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** A generated first-test report with the pet's identity frozen into pet_snapshot. */
    private function seedReport(): Report
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);
        $pet = Pet::create([
            'client_id' => $client->id, 'name' => 'Asiak', 'breed' => 'Labrador',
            'diet' => 'Kibble', 'sex' => 'female', 'date_of_birth' => '2020-05-01',
        ]);
        $test = Test::create([
            'pet_id' => $pet->id, 'client_id' => $client->id, 'order_id' => 'O'.uniqid(), 'sample_id' => 'S'.uniqid(),
            'report_date' => '2026-06-17', 'phylum_data' => ['Firmicutes' => 45, 'Proteobacteria' => 20],
            'diversity_score' => 2.4, 'species_richness' => 500, 'dysbiosis_score' => 0.4,
            'microbiome_classification' => 'Imbalanced', 'csv_data' => ['phylum_totals' => ['Firmicutes' => 45]],
        ]);

        return ReportGeneration::createReportFromTest($test->fresh())->fresh();
    }

    public function test_corrected_pet_name_syncs_into_snapshot_and_heading_on_plain_save(): void
    {
        $report = $this->seedReport();
        $pet = $report->pet;

        // Baseline: the generated snapshot froze the (wrong) name alongside the other fields.
        $this->assertFalse($report->isRetest(), 'fixture should be a first test, proving the sync is not retest-gated');
        $this->assertSame('Asiak', $report->pet_snapshot['name']);
        $frozen = $report->pet_snapshot; // capture every other frozen field for an unchanged-check

        // The name is corrected on the LIVE pet (as staff would do on the Pet record).
        $pet->update(['name' => 'Audrey']);

        // A regenerate was NOT run, so the snapshot is still stale right up to the save.
        $this->assertSame('Asiak', $report->fresh()->pet_snapshot['name']);

        // Plain Save in the report editor — no regenerate.
        Livewire::test(EditReport::class, ['record' => $report->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $report->fresh();

        // Name now matches the live pet.
        $this->assertSame('Audrey', $fresh->pet_snapshot['name']);

        // Every OTHER frozen field is untouched (name only is the fix).
        foreach (['breed', 'diet', 'sex', 'date_of_birth', 'health_notes'] as $field) {
            $this->assertSame($frozen[$field], $fresh->pet_snapshot[$field], "snapshot.$field must stay frozen");
        }

        // The rendered heading reflects the corrected name, not the stale one.
        $html = view('report.show', ['report' => $fresh->load([
            'client', 'pet.client', 'test', 'plan', 'catalogProducts', 'steps.products.catalogProduct',
        ])])->render();
        $this->assertStringContainsString('Audrey', $html);
        $this->assertStringNotContainsString('Asiak', $html);
    }

    public function test_save_does_not_fabricate_a_snapshot_when_none_was_frozen(): void
    {
        // An old/sample report with NO pet_snapshot: petField falls back to the live pet,
        // so the heading is already correct and we must not freeze a partial snapshot.
        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);
        $pet = Pet::create(['client_id' => $client->id, 'name' => 'Rex', 'diet' => 'Kibble']);
        $test = Test::create([
            'pet_id' => $pet->id, 'client_id' => $client->id, 'order_id' => 'O'.uniqid(), 'sample_id' => 'S'.uniqid(),
            'report_date' => '2026-06-17',
        ]);
        $report = Report::create([
            'client_id' => $client->id, 'pet_id' => $pet->id, 'test_id' => $test->id, 'status' => 'draft',
            'pet_snapshot' => null,
        ]);

        $pet->update(['name' => 'Rex II']);

        Livewire::test(EditReport::class, ['record' => $report->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        // Snapshot stays null (no partial freeze); the live pet still drives the heading.
        $this->assertNull($report->fresh()->pet_snapshot);
        $this->assertSame('Rex II', $report->fresh()->petField('name'));
    }
}
