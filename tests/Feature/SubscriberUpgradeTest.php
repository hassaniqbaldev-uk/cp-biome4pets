<?php

namespace Tests\Feature;

use App\Filament\Resources\ReportResource\Pages\ListReports;
use App\Filament\Widgets\PendingUpgradesTable;
use App\Models\CatalogProduct;
use App\Models\Client;
use App\Models\Pet;
use App\Models\Plan;
use App\Models\Report;
use App\Models\ReportStep;
use App\Models\Test;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Subscriber-vs-non-subscriber retest messaging. "Subscriber" is a PET-level flag
 * (pets.is_subscriber). On a retest, a subscriber who is NOT a Biome Balance pet is
 * never pushed to subscribe again: when the recommended plan has CHANGED they see an
 * upgrade card (price + a "request this upgrade" button); when it is unchanged they
 * see nothing. Non-subscribers, first tests, and existing reports are unchanged.
 * The request records a pending upgrade (idempotently) and notifies admins; staff
 * clear it with "Mark upgrade done".
 */
class SubscriberUpgradeTest extends TestCase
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

    private function makePlan(string $name): Plan
    {
        return Plan::create([
            'key' => 'p-'.uniqid(), 'name' => $name, 'enabled' => true,
            'subscription_available' => true, 'subscription_url' => 'https://loop.test/x',
            'subscription_price' => '£29.75 / month',
        ]);
    }

    /**
     * A published report with a one-step plan + an available subscription snapshot so
     * the subscribe region renders. Optional $retestOf links it as a retest.
     */
    private function makeReport(Pet $pet, Client $client, Plan $plan, ?int $retestOf = null): Report
    {
        $test = Test::create([
            'pet_id' => $pet->id, 'client_id' => $client->id, 'order_id' => 'O'.uniqid(), 'sample_id' => 'S'.uniqid(),
            'report_date' => '2026-06-17', 'phylum_data' => ['Firmicutes' => 40], 'diversity_score' => 2.4,
            'csv_data' => ['phylum_totals' => []],
        ]);
        $report = Report::create([
            'client_id' => $client->id, 'pet_id' => $pet->id, 'test_id' => $test->id, 'plan_id' => $plan->id,
            'status' => 'published', 'pet_snapshot' => ['name' => $pet->name], 'plan_intro' => 'Restores balance.',
            'retest_of_report_id' => $retestOf,
            'subscription_snapshot' => [
                'available' => true, 'price' => '£29.75 / month', 'url' => 'https://loop.test/x', 'includes' => [],
            ],
        ]);
        $step = ReportStep::create(['report_id' => $report->id, 'title' => 'Step 1', 'type' => 'product', 'stage_label' => 'Phase 1', 'position' => 0]);
        $amr = CatalogProduct::create(['name' => 'PetBiome AMR', 'price' => 35, 'is_active' => true]);
        $step->products()->create(['catalog_product_id' => $amr->id, 'duration' => '3 months', 'inclusion' => 'included', 'position' => 0]);

        return $report->fresh();
    }

    private function pet(bool $subscriber = false, bool $biomeBalance = false): array
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'o'.uniqid().'@e.com']);
        $pet = Pet::create([
            'client_id' => $client->id, 'name' => 'Lola',
            'is_subscriber' => $subscriber, 'biome_balance' => $biomeBalance,
        ]);

        return [$pet, $client];
    }

    private function web(Report $r): string
    {
        return $this->get('/report/'.$r->public_token)->assertOk()->getContent();
    }

    /** Build an original (plan A) + a retest (plan A if unchanged, plan B if changed). */
    private function retest(Pet $pet, Client $client, bool $planChanged): Report
    {
        $planA = $this->makePlan('Plan A');
        $original = $this->makeReport($pet, $client, $planA);
        $retestPlan = $planChanged ? $this->makePlan('Plan B') : $planA;

        return $this->makeReport($pet, $client, $retestPlan, $original->id);
    }

    // ── Rendering ────────────────────────────────────────────────────────────

    public function test_non_subscriber_retest_shows_normal_subscribe_panel(): void
    {
        [$pet, $client] = $this->pet(subscriber: false);
        $web = $this->web($this->retest($pet, $client, planChanged: true));

        $this->assertStringContainsString('Ready to get started?', $web);   // closing nudge
        $this->assertStringContainsString('Subscribe to plan', $web);        // panel CTA
        $this->assertStringNotContainsString('A better plan for', $web);     // no upgrade card
    }

    public function test_subscriber_retest_plan_changed_shows_upgrade_card(): void
    {
        [$pet, $client] = $this->pet(subscriber: true);
        $web = $this->web($this->retest($pet, $client, planChanged: true));

        // Upgrade card with the price + the request button.
        $this->assertStringContainsString('A better plan for', $web);
        $this->assertStringContainsString('£29.75 / month', $web);
        $this->assertStringContainsString('Request this upgrade', $web);

        // The normal "subscribe now" push is gone.
        $this->assertStringNotContainsString('Subscribe to plan', $web);
        $this->assertStringNotContainsString('Ready to get started?', $web);
    }

    public function test_subscriber_retest_plan_unchanged_shows_nothing(): void
    {
        [$pet, $client] = $this->pet(subscriber: true);
        $web = $this->web($this->retest($pet, $client, planChanged: false));

        $this->assertStringNotContainsString('A better plan for', $web);     // no upgrade card
        $this->assertStringNotContainsString('Subscribe to plan', $web);     // no subscribe panel
        $this->assertStringNotContainsString('Ready to get started?', $web); // no nudge
    }

    public function test_biome_balance_subscriber_retest_shows_bb_box_no_upgrade(): void
    {
        [$pet, $client] = $this->pet(subscriber: true, biomeBalance: true);
        $web = $this->web($this->retest($pet, $client, planChanged: true));

        $this->assertStringContainsString('Your Biome Balance Programme', $web); // BB box wins
        $this->assertStringNotContainsString('A better plan for', $web);         // no upgrade card
    }

    public function test_first_test_report_unchanged(): void
    {
        // A non-subscriber first test (no retest link): normal subscribe push, no upgrade.
        [$pet, $client] = $this->pet(subscriber: false);
        $web = $this->web($this->makeReport($pet, $client, $this->makePlan('Plan A')));

        $this->assertStringContainsString('Ready to get started?', $web);
        $this->assertStringNotContainsString('A better plan for', $web);
    }

    public function test_plan_change_line_hidden_for_subscriber_upgrade_shown_for_normal_retest(): void
    {
        // Normal (non-subscriber) retest with a changed plan: the plan-change line shows.
        [$pet1, $client1] = $this->pet(subscriber: false);
        $normal = $this->web($this->retest($pet1, $client1, planChanged: true));
        $this->assertStringContainsString('Plan updated: Plan A', $normal);

        // Subscriber upgrade: the line is suppressed (never name a subscriber's old plan).
        [$pet2, $client2] = $this->pet(subscriber: true);
        $subscriber = $this->web($this->retest($pet2, $client2, planChanged: true));
        $this->assertStringContainsString('A better plan for', $subscriber);  // upgrade card present
        $this->assertStringNotContainsString('Plan updated:', $subscriber);   // but no plan-change line
    }

    // ── Request-upgrade endpoint ───────────────────────────────────────────────

    public function test_request_upgrade_records_state_notifies_and_is_idempotent(): void
    {
        // Two admins to notify.
        User::create(['name' => 'A1', 'email' => 'a1'.uniqid().'@e.com', 'password' => bcrypt('x'), 'role' => User::ROLE_ADMIN]);
        User::create(['name' => 'A2', 'email' => 'a2'.uniqid().'@e.com', 'password' => bcrypt('x'), 'role' => User::ROLE_SUPER_ADMIN]);

        [$pet, $client] = $this->pet(subscriber: true);
        $report = $this->retest($pet, $client, planChanged: true);

        $this->post('/report/'.$report->public_token.'/request-upgrade')
            ->assertRedirect(route('report.show', ['token' => $report->public_token]));

        $report->refresh();
        $this->assertNotNull($report->upgrade_requested_at);
        $this->assertSame($report->plan_id, $report->upgrade_target_plan_id);
        $this->assertNull($report->upgrade_actioned_at);

        // One database notification per admin.
        $this->assertSame(2, DB::table('notifications')->count());
        $firstStamp = $report->upgrade_requested_at;

        // Second POST is a no-op: no new timestamp, no second notification.
        $this->post('/report/'.$report->public_token.'/request-upgrade')
            ->assertRedirect(route('report.show', ['token' => $report->public_token]));

        $report->refresh();
        $this->assertEquals($firstStamp, $report->upgrade_requested_at);
        $this->assertSame(2, DB::table('notifications')->count());
    }

    public function test_request_upgrade_on_an_upgraded_report_flips_the_button_to_received(): void
    {
        [$pet, $client] = $this->pet(subscriber: true);
        $report = $this->retest($pet, $client, planChanged: true);

        $this->post('/report/'.$report->public_token.'/request-upgrade');

        $web = $this->web($report->fresh());
        $this->assertStringContainsString("Request received, we'll be in touch", $web);
        $this->assertStringNotContainsString('Request this upgrade', $web);
    }

    // ── Admin: mark done + dashboard widget + pending filter ────────────────────

    private function actingAdmin(): void
    {
        $this->actingAs(User::create([
            'name' => 'Admin', 'email' => 'admin'.uniqid().'@e.com', 'password' => bcrypt('x'), 'role' => User::ROLE_ADMIN,
        ]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_mark_done_stamps_actioned_and_clears_from_pending(): void
    {
        $this->actingAdmin();

        [$pet, $client] = $this->pet(subscriber: true);
        $pending = $this->retest($pet, $client, planChanged: true);
        $pending->update(['upgrade_requested_at' => now()]);

        Livewire::test(ListReports::class)
            ->callTableAction('mark_upgrade_done', $pending);

        $this->assertNotNull($pending->fresh()->upgrade_actioned_at);
    }

    public function test_dashboard_widget_and_pending_filter_show_only_not_actioned(): void
    {
        $this->actingAdmin();

        [$pet1, $client1] = $this->pet(subscriber: true);
        $pending = $this->retest($pet1, $client1, planChanged: true);
        $pending->update(['upgrade_requested_at' => now()]);

        [$pet2, $client2] = $this->pet(subscriber: true);
        $actioned = $this->retest($pet2, $client2, planChanged: true);
        $actioned->update(['upgrade_requested_at' => now()->subDay(), 'upgrade_actioned_at' => now()]);

        // Widget lists only the pending (not-yet-actioned) request.
        Livewire::test(PendingUpgradesTable::class)
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$actioned]);

        // Reports-list "Upgrade pending" filter shows only the pending one.
        Livewire::test(ListReports::class)
            ->filterTable('upgrade_status', 'pending')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$actioned]);
    }
}
