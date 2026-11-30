<?php

/**
 * TEMPORARY, READ-ONLY diagnostic — DELETE AFTER USE.
 *
 * Lists the reports where the Boil & Broth bone broth block WOULD show on the
 * public report page. Visibility is decided by the EXACT same condition the web
 * template uses (resources/views/report/show.blade.php calls
 * App\Support\BoneBroth::forReport), which itself owns the dysbiosis-Low gate
 * (ReportContent::dysbiosisBand), the "not already in the plan" check, and the
 * "picked flavour's catalog product exists with a url" check. This script does
 * NOT reimplement any of those thresholds — it just calls forReport() per report
 * and reports the ones that return a payload.
 *
 * Strictly read-only: only SELECT queries (Eloquent reads), no writes/saves.
 * Token-gated with hash_equals on a ?token= value.
 */

use App\Models\Report;
use App\Support\BoneBroth;
use App\Support\ReportContent;

// ── Token gate ──────────────────────────────────────────────────────────────
const FIND_BB_TOKEN = 'cb58afff08f566b35b6fbd9d49014e53a4b5c8c6be32f04e';

header('Content-Type: text/plain; charset=utf-8');

$provided = (string) ($_GET['token'] ?? '');
if ($provided === '' || ! hash_equals(FIND_BB_TOKEN, $provided)) {
    http_response_code(403);
    echo "Forbidden\n";
    exit;
}

// ── Boot the framework (no request handling) ────────────────────────────────
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// ── Scan the most recent ~200 reports ───────────────────────────────────────
$limit = 200;

$reports = Report::query()
    ->latest('id')
    ->limit($limit)
    // Everything BoneBroth::forReport touches, so the gate runs without N+1:
    //   dysbiosis band (test proxy), plan/catalog bone-broth marker, pet name.
    ->with(['test', 'pet.client', 'client', 'catalogProducts', 'steps.products.catalogProduct'])
    ->get();

$qualifying = [];
foreach ($reports as $report) {
    if (BoneBroth::forReport($report) !== null) {
        $qualifying[] = $report;
    }
}

// ── Output (plain text) ─────────────────────────────────────────────────────
echo "Bone broth block — reports where it WOULD show on the public report page\n";
echo "Scanned the most recent {$reports->count()} report(s) (limit {$limit}).\n";
echo 'Qualifying: ' . count($qualifying) . "\n";
echo str_repeat('=', 78) . "\n\n";

if (count($qualifying) === 0) {
    echo "No reports in this window currently qualify for the bone broth block.\n";
    exit;
}

foreach ($qualifying as $report) {
    $petName = (string) ($report->petField('name') ?: '—');
    $clientName = (string) ($report->client?->name ?: '—');
    $dysbiosis = $report->dysbiosis_score;              // proxied from the test when null
    $band = ReportContent::dysbiosisBand((float) ($dysbiosis ?? 0))['label'];
    $url = route('report.show', $report->public_token);

    echo 'Report #' . $report->id . "\n";
    echo '  Pet:       ' . $petName . "\n";
    echo '  Client:    ' . $clientName . "\n";
    echo '  Dysbiosis: ' . (is_null($dysbiosis) ? '—' : rtrim(rtrim(number_format((float) $dysbiosis, 3), '0'), '.'))
        . ' (' . $band . ')' . "\n";
    echo '  URL:       ' . $url . "\n\n";
}
