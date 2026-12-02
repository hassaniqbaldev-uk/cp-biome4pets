{{--
    ============================================================================
    THIS REPORT RENDERS IN TWO PLACES:
      - Web view : resources/views/report/show.blade.php   (this file)
      - PDF      : resources/views/report/pdf.blade.php     (DomPDF download)

    They are SEPARATE templates on purpose: DomPDF cannot use this view's
    Tailwind CSS or its Chart.js charts. Styling is duplicated by necessity and
    will not be shared. SHARED CONTENT/DATA lives in app/Support/ReportContent.php
    (microbes, insights, phylum colours, healthy-dog baseline) so it stays in
    sync across both templates.

    >>> IF YOU CHANGE REPORT CONTENT OR LAYOUT, UPDATE BOTH TEMPLATES. <<<
    See docs/report-pdf.md.
    ============================================================================
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>{{ $report->petField('name') }} - Petbiome Microbiome Profile</title>
    <link rel="icon" type="image/png" href="/favicon-96x96.png" sizes="96x96">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    {{-- Feedbucket is a STAFF feedback widget — only inject it for an authenticated
         admin previewing the report, never for public/customer report viewers. --}}
    @auth
        @include('partials.feedbucket')
    @endauth
    <link rel="stylesheet" href="{{ asset('css/report.css') }}">
    <style>
        /* Plan ("Recommended Next Steps") product cards — stack the fixed-square
           thumbnail to full-width on narrow screens so the content flows below.
           !important overrides the inline flex/width/height on the thumb. */
        @media (max-width: 600px) {
            .plan-product__thumb {
                flex: 0 0 auto !important;
                width: 100% !important;
                height: 180px !important;
            }
        }

        /* B1 — Subscribe pricing box: below the sm breakpoint, stack both columns
           full-width. !important overrides the inline `flex:0 1 65/35%` +
           `min-width:300/240px` that otherwise force horizontal overflow at ~375px
           and below (the usable width inside the card is only ~295px). */
        @media (max-width: 639px) {
            .sub-panel__info,
            .sub-panel__price {
                flex: 1 1 100% !important;
                min-width: 0 !important;
            }
        }

        /* D2 — "Your plan at a glance": tidy even 2-col grid on mobile, so a lone
           last box no longer stretches full-width (from flex:1). */
        @media (max-width: 600px) {
            .phase-strip {
                display: grid !important;
                grid-template-columns: 1fr 1fr !important;
            }
            .phase-strip > div {
                min-width: 0 !important;
            }
        }

        /* D1 — diversity slider band labels: shrink so the three labels
           (incl. "Medium (1.9–2.5)") don't collide on narrow screens. */
        @media (max-width: 420px) {
            .slider-band-labels { font-size: 11px !important; }
        }

        /* Retest progress — specialist rows reflow to one stacked block per row on
           narrow screens: name + status on the top line, the original→retest figures
           and target range on the line below. No horizontal scroll. (!important
           overrides the inline display rules.) */
        @media (max-width: 600px) {
            .rt-spec-head { display: none !important; }
            .rt-spec-row {
                display: block !important;
                border: 1px solid #e5e7eb !important;
                border-radius: 12px !important;
                padding: 12px 14px !important;
                margin-top: 8px !important;
            }
            .rt-spec-row .rt-spec-name {
                display: flex !important;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
            }
            .rt-spec-row .rt-spec-status-mobile { display: inline !important; }
            .rt-spec-row .rt-spec-status-desktop { display: none !important; }
            .rt-spec-row .rt-spec-figs {
                justify-content: space-between;
                margin-top: 8px;
            }
            .rt-spec-row .rt-spec-figs > span {
                width: auto !important;
                text-align: left !important;
            }
        }
    </style>
    {{-- Flag JS as available before first paint so scroll-reveal can hide-then-reveal
         without flashing. With JS off, this never runs and all content stays visible. --}}
    <script>document.documentElement.classList.add('js');</script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-light-grey text-gray-800">

    {{-- Admin-only preview overlay. Shown ONLY when a logged-in admin is previewing an
         UNPUBLISHED report (ReportController::show passes $adminPreview = true for that
         case, never for a public/published view). A distinct fixed amber bar makes it
         obvious this is a staff-only preview and that the public sees a holding page. --}}
    @if (($adminPreview ?? false) === true)
        <div role="status" style="position:fixed;top:0;left:0;right:0;z-index:9999;background:#b45309;color:#fff;padding:10px 16px;text-align:center;font-size:14px;font-weight:600;line-height:1.4;box-shadow:0 2px 10px rgba(0,0,0,0.25);">
            Admin preview: this report is not published yet. Customers currently see a &lsquo;being finalised&rsquo; page at this link.
        </div>
        {{-- Spacer so the fixed banner doesn't cover the header below it. --}}
        <div aria-hidden="true" style="height:44px;"></div>
    @endif

    @php
        $phylumData = $report->phylum_data ?? [];
        $ownerName = !empty($report->petClient?->name) ? $report->petClient->name : 'Owner';
    @endphp

    {{-- ============================================================ --}}
    {{-- 1. HEADER --}}
    {{-- ============================================================ --}}
    <header>
        {{-- Top navy bar --}}
        <div class="bg-navy text-white">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 py-5 sm:py-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <img src="/images/biome4pets-logo-white.png" alt="Biome4Pets" style="height:54px; width:auto; display:block;">
                </div>
                {{-- The PDF route is PUBLISHED-ONLY for everyone (no admin exception),
                     so hide the download option while the report is unpublished (the
                     admin-preview case). It reappears once the report is published. --}}
                @if ($report->isPublished())
                <a
                    href="{{ route('report.pdf', $report->public_token) }}"
                    class="inline-flex items-center gap-2 bg-teal hover:bg-teal/90 text-white text-sm font-semibold py-2.5 px-5 rounded-lg shadow-sm hover:shadow-md hover:-translate-y-0.5 transition duration-300 whitespace-nowrap self-start sm:self-auto"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    Download PDF
                </a>
                @endif
            </div>
        </div>

        {{-- Hero banner --}}
        <div class="bg-gradient-to-b from-white/50 to-light-blue">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 py-12 sm:py-16 text-center">
                {{-- Logo --}}
                <img
                    src="/images/biome4pets-logo.png"
                    alt="Biome4Pets - Microbiome Testing Service"
                    class="mx-auto w-44 sm:w-52 h-auto mb-8 sm:mb-10"
                />

                {{-- Title --}}
                <h2 class="text-4xl sm:text-5xl font-extrabold text-navy tracking-tight mb-5">Petbiome Microbiome Profile</h2>
                <div class="mx-auto h-1 w-16 bg-teal rounded-full mb-8 sm:mb-10"></div>

                {{-- Owner / Pet cover card --}}
                <div class="lift mx-auto max-w-md bg-white/70 backdrop-blur-sm ring-1 ring-white/70 rounded-2xl shadow-[0_18px_48px_-24px_rgba(48,28,71,0.30)] px-4 py-5 sm:px-6">
                    <div class="grid grid-cols-1 sm:grid-cols-2 divide-y sm:divide-y-0 sm:divide-x divide-navy/10">
                        <div class="px-6 py-3 sm:py-2 text-center">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-teal mb-1.5">Owner</p>
                            <p class="text-lg sm:text-xl font-bold text-navy leading-tight">{{ $ownerName }}</p>
                        </div>
                        <div class="px-6 py-3 sm:py-2 text-center">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-teal mb-1.5">Pet</p>
                            <p class="text-lg sm:text-xl font-bold text-navy leading-tight">{{ $report->petField('name') ?? '-' }}</p>
                        </div>
                    </div>
                </div>

                {{-- Report date --}}
                <p class="mt-6 text-sm font-medium text-navy/55">{{ \Carbon\Carbon::parse($report->report_date)->format('F j, Y') }}</p>
            </div>
        </div>

        {{-- Contact bar --}}
        <div class="bg-navy/90 text-white text-xs sm:text-sm">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 py-2 flex flex-col sm:flex-row sm:justify-center gap-1 sm:gap-6 text-center">
                <span><a href="mailto:info@biome4pets.com" style="color:inherit; text-decoration:underline;">info@biome4pets.com</a></span>
                <span class="hidden sm:inline">&middot;</span>
                <span><a href="https://www.biome4pets.com" target="_blank" rel="noopener noreferrer" style="color:inherit; text-decoration:underline;">www.biome4pets.com</a></span>
            </div>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 sm:px-6 py-10 sm:py-14 space-y-12 sm:space-y-14">

        {{-- ============================================================ --}}
        {{-- RETEST PROGRESS (linked retests only) --}}
        {{-- Renders ENTIRELY from the frozen retest_comparison snapshot
             (app/Support/RetestComparison.php, frozen at generation) — no AI,
             no recalculation. Shown only when this report is linked to an
             earlier one as its retest. On a normal report nothing renders and
             the page is unchanged. Headline of a retest, so it sits first. --}}
        {{-- ============================================================ --}}
        @php
            $retestData = ($report->isRetest() && !empty($report->retest_comparison))
                ? $report->retest_comparison
                : null;
        @endphp
        @if($retestData)
        @php
            // Same semantic-tone → palette map the Microbiome Overview uses.
            $rtToneText = ['bad' => 'text-red-600', 'warn' => 'text-amber-600', 'good' => 'text-green-600'];

            // Effective overview = the frozen figures with any MANUAL override overlaid
            // (Report::retestOverviewEffective). A blank override leaves the computed value;
            // bands below still derive from whatever number is shown, so they can't disagree.
            $rtOverview = $report->retestOverviewEffective();
            $rtOrig = $rtOverview['original'] ?? [];
            $rtRe   = $rtOverview['retest'] ?? [];

            // Band words come from the portal's EXISTING helpers (no new thresholds):
            // diversity + richness as a normal report does; dysbiosis via its band too.
            $divOrig = (float) ($rtOrig['diversity'] ?? 0);
            $divRe   = (float) ($rtRe['diversity'] ?? 0);
            $srOrig  = (float) ($rtOrig['species_richness'] ?? 0);
            $srRe    = (float) ($rtRe['species_richness'] ?? 0);
            $fbOrig  = (float) ($rtOrig['firmicutes_bacteroidetes_ratio'] ?? 0);
            $fbRe    = (float) ($rtRe['firmicutes_bacteroidetes_ratio'] ?? 0);

            $rtCards = [
                [
                    'title' => 'Diversity (Shannon)',
                    'caption' => 'Higher is generally healthier.',
                    'origVal' => \App\Support\ReportContent::num($divOrig),
                    'reVal' => \App\Support\ReportContent::num($divRe),
                    'origBand' => \App\Support\ReportContent::diversityBand($divOrig),
                    'reBand' => \App\Support\ReportContent::diversityBand($divRe),
                ],
                [
                    'title' => 'Species detected',
                    'caption' => 'Number of distinct species found.',
                    'origVal' => (string) (int) $srOrig,
                    'reVal' => (string) (int) $srRe,
                    'origBand' => \App\Support\ReportContent::richnessBand($srOrig),
                    'reBand' => \App\Support\ReportContent::richnessBand($srRe),
                ],
                [
                    'title' => 'Dysbiosis (F/B ratio)',
                    'caption' => 'Firmicutes to Bacteroidetes balance.',
                    'origVal' => \App\Support\ReportContent::num($fbOrig),
                    'reVal' => \App\Support\ReportContent::num($fbRe),
                    'origBand' => \App\Support\ReportContent::dysbiosisBand($fbOrig),
                    'reBand' => \App\Support\ReportContent::dysbiosisBand($fbRe),
                ],
            ];

            // Major groups: PHYLA only, present at >= 1% in either test, ordered by the
            // larger of the two values. First three are the headline shifts.
            $rtPhyla = collect($retestData['taxa']['phylum'] ?? [])
                ->filter(fn ($p) => ((float) ($p['original_pct'] ?? 0)) >= 1.0 || ((float) ($p['retest_pct'] ?? 0)) >= 1.0)
                ->sortByDesc(fn ($p) => max((float) ($p['original_pct'] ?? 0), (float) ($p['retest_pct'] ?? 0)))
                ->values();
            $rtMainShifts = $rtPhyla->take(3);
            $rtOtherGroups = $rtPhyla->slice(3)->values();

            // Neutral direction glyphs (no colour) — a plain cue, not a verdict.
            $rtArrow = ['up' => '&uarr;', 'down' => '&darr;', 'flat' => '&rarr;'];

            // Six specialists read from the frozen snapshot (taxa['genus']); status is
            // rule-based against the config ranges — no re-parsing, no new calculation.
            $rtSpecialists = \App\Support\ReportContent::specialistRecovery($retestData);
            // This block is INLINE-styled (like the plan/subscribe sections) rather than
            // Tailwind-classed, because public/css/report.css is a purged launch-era
            // artifact that new utilities aren't compiled into. Status tone → hex,
            // extending the shared tones with 'accent' (teal) and 'muted'.
            $rtStatusHex = [
                'good' => '#16a34a', 'warn' => '#d97706', 'bad' => '#dc2626',
                'accent' => '#4654A4', 'muted' => '#6b7280',
            ];

            // Key Changes: the team's edited copy when present, else the deterministic
            // default derived from the snapshot (Report::keyChanges, step 7a/7b). Null
            // for a non-retest → the block below renders nothing.
            $rtKeyChanges = $report->keyChanges();

            // AI retest summary (step 10a; editable in step 10b). Conclusion headlines the
            // section; the five parts render after the data blocks. Each part only when
            // non-empty, and the block only when any part has text (so before the first
            // regenerate nothing shows).
            $retestSummary = is_array($report->retest_summary) ? $report->retest_summary : [];
            $rtConclusion = trim((string) ($retestSummary['conclusion'] ?? ''));
            $rtSummaryParts = [
                ['label' => 'Where we started', 'text' => trim((string) ($retestSummary['started'] ?? ''))],
                ['label' => 'What has improved', 'text' => trim((string) ($retestSummary['improved'] ?? ''))],
                ['label' => 'What still needs attention', 'text' => trim((string) ($retestSummary['attention'] ?? ''))],
                ['label' => 'What this means', 'text' => trim((string) ($retestSummary['meaning'] ?? ''))],
            ];
            // "What we recommend next" is rendered specially: a DETERMINISTIC plan sentence
            // (composed live from the plan, never stored) above the AI's plan-agnostic prose.
            $rtRecommendSentence = $report->retestRecommendedPlanSentence();
            $rtRecommendProse = trim((string) ($retestSummary['recommend'] ?? ''));
            $rtHasRecommend = ($rtRecommendSentence !== '' || $rtRecommendProse !== '');
            $rtHasSummaryParts = $rtHasRecommend || collect($rtSummaryParts)->contains(fn ($p) => $p['text'] !== '');
        @endphp
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Retest Progress</h2>
            </div>
            <div class="report-body space-y-8">
                {{-- AI summary CONCLUSION — short headline at the top of the retest section
                     (above the overview). Only when non-empty. --}}
                @if($rtConclusion !== '')
                    <p class="text-navy" style="font-size:18px; font-weight:700; line-height:1.4; margin:0;">{{ $rtConclusion }}</p>
                @endif

                <p class="text-gray-700 leading-relaxed">This is a follow-up test. The figures below compare your dog's original results with this retest, so you can see how the microbiome has changed.</p>

                {{-- 1. OVERVIEW — three cards, original → retest (retest emphasised). --}}
                <div>
                    <h3 class="font-bold text-navy text-base mb-4">Overview</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        @foreach($rtCards as $card)
                            <div class="border border-gray-200 rounded-2xl p-5 text-center lift">
                                <p class="text-sm font-semibold text-gray-500 mb-3">{{ $card['title'] }}</p>
                                <div class="flex items-center justify-center gap-3">
                                    <div class="text-center">
                                        {{-- Inline colour/spacing: text-gray-400 / mt-0.5 aren't in the purged report.css. --}}
                                        <p class="text-2xl font-bold" style="color:#9ca3af;">{{ $card['origVal'] }}</p>
                                        <p class="text-xs font-semibold {{ $rtToneText[$card['origBand']['tone']] }}" style="margin-top:0.125rem;">{{ $card['origBand']['label'] }}</p>
                                    </div>
                                    <span class="text-xl" style="color:#d1d5db;" aria-hidden="true">&rarr;</span>
                                    <div class="text-center">
                                        <p class="text-3xl font-extrabold text-teal">{{ $card['reVal'] }}</p>
                                        <p class="text-xs font-semibold {{ $rtToneText[$card['reBand']['tone']] }}" style="margin-top:0.125rem;">{{ $card['reBand']['label'] }}</p>
                                    </div>
                                </div>
                                <p class="text-xs text-gray-500 mt-3">{{ $card['caption'] }}</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="text-xs mt-2 text-center" style="color:#9ca3af;">Original &rarr; retest</p>
                </div>

                {{-- 1b. KEY CHANGES — the biggest movers (from Report::keyChanges: the
                     team's edited copy, else the snapshot default). Two boxes:
                     "New priorities" (increases, amber labels) and "Improved"
                     (decreases, green labels). Inline-styled; the two boxes stack to
                     one column on narrow screens via the compiled grid classes. --}}
                @if($rtKeyChanges && (!empty($rtKeyChanges['increases']) || !empty($rtKeyChanges['decreases'])))
                @php
                    $rtKcBoxes = [
                        ['label' => 'New priorities', 'rows' => $rtKeyChanges['increases'] ?? [], 'hex' => '#d97706'],
                        ['label' => 'Improved',       'rows' => $rtKeyChanges['decreases'] ?? [], 'hex' => '#16a34a'],
                    ];
                @endphp
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($rtKcBoxes as $box)
                        @if(!empty($box['rows']))
                        <div class="border border-gray-200 rounded-2xl p-5 lift">
                            <h3 class="font-bold text-navy text-base mb-3">{{ $box['label'] }}</h3>
                            <div class="divide-y">
                                @foreach($box['rows'] as $row)
                                    <div class="flex items-center justify-between gap-3 py-2.5" style="border-color:#f3f4f6;">
                                        <div style="min-width:0;">
                                            <div class="text-sm font-semibold text-navy">{{ $row['name'] }}</div>
                                            <div class="text-xs font-semibold" style="color:{{ $box['hex'] }}; margin-top:0.125rem;">{{ $row['label'] }}</div>
                                        </div>
                                        <span class="text-sm whitespace-nowrap">
                                            <span style="color:#9ca3af;">{{ \App\Support\ReportContent::num($row['original_pct']) }}%</span>
                                            <span style="color:#d1d5db; margin:0 0.25rem;" aria-hidden="true">&rarr;</span>
                                            <span class="font-bold text-teal">{{ \App\Support\ReportContent::num($row['retest_pct']) }}%</span>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @endif
                    @endforeach
                </div>
                @endif

                {{-- 2. MAJOR GROUPS — phyla only, original% → retest% + direction. --}}
                @if($rtPhyla->isNotEmpty())
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @php
                        $rtGroupBoxes = [
                            ['label' => 'Main community shifts', 'rows' => $rtMainShifts],
                            ['label' => 'Other important groups', 'rows' => $rtOtherGroups],
                        ];
                    @endphp
                    @foreach($rtGroupBoxes as $box)
                        @if($box['rows']->isNotEmpty())
                        <div class="border border-gray-200 rounded-2xl p-5 lift">
                            <h3 class="font-bold text-navy text-base mb-3">{{ $box['label'] }}</h3>
                            {{-- divide-y is compiled; the divide colour (gray-100) and the
                                 grey/arrow utilities are not, so set those inline. --}}
                            <div class="divide-y">
                                @foreach($box['rows'] as $p)
                                    <div class="flex items-center justify-between gap-3 py-2.5" style="border-color:#f3f4f6;">
                                        <span class="text-sm font-semibold text-navy">{{ $p['name'] }}</span>
                                        <span class="text-sm whitespace-nowrap">
                                            <span style="color:#9ca3af;">{{ \App\Support\ReportContent::num($p['original_pct']) }}%</span>
                                            <span style="color:#d1d5db; margin:0 0.25rem;" aria-hidden="true">&rarr;</span>
                                            <span class="font-bold text-teal">{{ \App\Support\ReportContent::num($p['retest_pct']) }}%</span>
                                            <span style="color:#9ca3af; margin-left:0.375rem;" aria-hidden="true">{!! $rtArrow[$p['direction']] ?? '' !!}</span>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @endif
                    @endforeach
                </div>
                @endif

                {{-- 3. SPECIALIST RECOVERY — six key beneficial genera vs their target
                     ranges, with a rule-based status. Inline-styled (report.css is a
                     purged artifact); responsive via the .rt-spec-* rules in the page
                     <style> block — a row table on wide screens that reflows to one
                     stacked block per specialist on narrow (name + status on top,
                     figures + target below), no horizontal scroll. Mirrors the
                     plan/subscribe sections' inline-style + @media convention. --}}
                <div>
                    <h3 style="font-size:16px; font-weight:700; color:#301C47; margin:0 0 2px;">Specialist recovery</h3>
                    <p style="font-size:14px; color:#6b7280; margin:0 0 12px;">How six key beneficial bacteria compare with their target ranges on this retest.</p>

                    {{-- Column headers (wide screens only; hidden on the stacked mobile layout). --}}
                    <div class="rt-spec-head" style="display:flex; align-items:center; gap:12px; padding:0 2px 6px; border-bottom:1px solid #e5e7eb; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:#6b7280;">
                        <span style="flex:1;">Specialist</span>
                        <span style="width:150px; text-align:right;">Original &rarr; retest</span>
                        <span style="width:92px; text-align:right;">Target</span>
                        <span style="width:150px; text-align:right;">Status</span>
                    </div>

                    @foreach($rtSpecialists as $sp)
                        @php $spHex = $rtStatusHex[$sp['status']['tone']] ?? '#6b7280'; @endphp
                        <div class="rt-spec-row" style="display:flex; align-items:center; gap:12px; padding:10px 2px; border-bottom:1px solid #f0f0f2;">
                            {{-- Name, with the status inline on the mobile top line only. --}}
                            <div class="rt-spec-name" style="flex:1;">
                                <span style="font-size:14px; font-weight:600; color:#301C47;">{{ $sp['name'] }}</span>
                                <span class="rt-spec-status-mobile" style="display:none; font-size:14px; font-weight:700; color:{{ $spHex }};">{!! $rtArrow[$sp['direction']] ?? '' !!} {{ $sp['status']['label'] }}</span>
                            </div>
                            {{-- Figures + target range (drop to their own line on mobile). --}}
                            <div class="rt-spec-figs" style="display:flex; align-items:center; gap:12px;">
                                <span style="width:150px; text-align:right; font-size:14px; white-space:nowrap;">
                                    <span style="color:#9aa3ad;">{{ number_format($sp['original_pct'], 2) }}%</span>
                                    <span style="color:#c9ced6;" aria-hidden="true">&nbsp;&rarr;&nbsp;</span>
                                    <span style="font-weight:700; color:#4654A4;">{{ number_format($sp['retest_pct'], 2) }}%</span>
                                </span>
                                <span style="width:92px; text-align:right; font-size:14px; color:#6b7280; white-space:nowrap;">{{ number_format($sp['target_low'], 1) }}&ndash;{{ number_format($sp['target_high'], 1) }}%</span>
                            </div>
                            {{-- Status (wide screens only, right-aligned). --}}
                            <span class="rt-spec-status-desktop" style="width:150px; text-align:right; font-size:14px; font-weight:700; color:{{ $spHex }}; white-space:nowrap;">{!! $rtArrow[$sp['direction']] ?? '' !!} {{ $sp['status']['label'] }}</span>
                        </div>
                    @endforeach
                </div>

                {{-- 4. RETEST SUMMARY — the AI's five parts, after the four data blocks.
                     Each part only when non-empty; the whole block only when any part has
                     text. Reuses the report's prose styling. --}}
                @if($rtHasSummaryParts)
                <div>
                    <h3 class="font-bold text-navy text-base mb-3">Retest summary</h3>
                    <div class="space-y-4">
                        @foreach($rtSummaryParts as $part)
                            @if($part['text'] !== '')
                            <div>
                                <h4 class="font-bold text-navy text-sm" style="margin:0 0 2px;">{{ $part['label'] }}</h4>
                                <p class="text-gray-700 leading-relaxed" style="margin:0;">{{ $part['text'] }}</p>
                            </div>
                            @endif
                        @endforeach
                        {{-- What we recommend next: deterministic plan sentence (live, never
                             stored) above the AI's plan-agnostic prose. --}}
                        @if($rtHasRecommend)
                        <div>
                            <h4 class="font-bold text-navy text-sm" style="margin:0 0 2px;">What we recommend next</h4>
                            @if($rtRecommendSentence !== '')
                                <p class="text-gray-700 leading-relaxed" style="margin:0; font-weight:600;">{{ $rtRecommendSentence }}</p>
                            @endif
                            @if($rtRecommendProse !== '')
                                <p class="text-gray-700 leading-relaxed" style="margin:{{ $rtRecommendSentence !== '' ? '4px 0 0' : '0' }};">{{ $rtRecommendProse }}</p>
                            @endif
                        </div>
                        @endif
                    </div>
                </div>
                @endif
            </div>
        </section>
        @endif

        {{-- ============================================================ --}}
        {{-- 2. VETERINARY SUMMARY (Static) --}}
        {{-- ============================================================ --}}
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Veterinary Summary</h2>
            </div>
            <div class="report-body space-y-6">
                <p class="text-gray-700 leading-relaxed">This is the most important section of your report. Imbalances in the gut microbiome (dysbiosis) can contribute to inflammation, digestive issues, and reduced gut stability. These are often driven by specific bacterial groups that disrupt normal gut function. We have identified key imbalances in your dog's microbiome. Addressing these is the most effective way to restore balance and improve overall health.</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="bg-light-blue rounded-2xl p-5 lift">
                        <h3 class="font-bold text-navy mb-2">Priority Guidance</h3>
                        <p class="text-sm text-navy/80">Focus on the recommendations in this section before making other dietary changes. Correcting the primary imbalance may reduce the need for further intervention.</p>
                    </div>
                    <div class="bg-light-blue rounded-2xl p-5 lift">
                        <h3 class="font-bold text-navy mb-2">Summary of Findings</h3>
                        <p class="text-sm text-navy/80">On the next page is a summary of the dysbiosis identified, along with targeted recommendations to help restore balance.</p>
                        <p class="text-sm text-navy/80 mt-2">Support: For questions or further guidance, contact <a href="mailto:info@biome4pets.com" style="color:inherit; text-decoration:underline;">info@biome4pets.com</a></p>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============================================================ --}}
        {{-- YOUR DOG'S PERSONAL SUMMARY --}}
        {{-- ============================================================ --}}
        @php
            // Pet name reused from the hero accessor, with a readable fallback.
            $petName = $report->petField('name') ?: 'your dog';
            // Boilerplate, same for every report. {pet}/{Pet} are swapped for
            // the pet's (proper-noun) name — both tokens map to the same value.
            $signsOfStability = trim((string) \App\Models\Setting::get(\App\Models\Setting::SIGNS_OF_STABILITY, ''));
            $signsOfStability = $signsOfStability !== ''
                ? str_replace(['{pet}', '{Pet}'], $petName, $signsOfStability)
                : '';
        @endphp
        @if(filled($report->ai_summary) || !empty($report->vet_summary) || !empty($report->recommended_actions) || filled($report->goal) || filled($report->vet_notes) || $signsOfStability !== '')
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Your Dog's Personal Summary</h2>
            </div>
            <div class="report-body space-y-4">
                @if(filled($report->ai_summary))
                    <p class="text-gray-700 leading-relaxed">{{ $report->ai_summary }}</p>
                @endif

                @if(!empty($report->vet_summary))
                    <p class="text-gray-700 leading-relaxed">{{ $report->vet_summary }}</p>
                @endif

                @if(filled($report->goal))
                    <h3 class="font-bold text-navy text-base">Goal</h3>
                    <div class="border-l-4 border-teal pl-4">
                        <p class="text-gray-700 leading-relaxed whitespace-pre-line">{{ $report->goal }}</p>
                    </div>
                @endif

                @if(!empty($report->recommended_actions))
                    <h3 class="font-bold text-navy text-base">Recommended Actions</h3>
                    <div class="border-l-4 border-teal pl-4">
                        <p class="text-gray-700 leading-relaxed whitespace-pre-line">{{ $report->recommended_actions }}</p>
                    </div>
                @endif

                @if(filled($report->vet_notes))
                    <h3 class="font-bold text-navy text-base">Additional Notes</h3>
                    <p class="text-gray-700 leading-relaxed whitespace-pre-line">{{ $report->vet_notes }}</p>
                @endif

                @if($signsOfStability !== '')
                    <h3 class="font-bold text-navy text-base">Signs of Stability</h3>
                    <p class="text-gray-700 leading-relaxed whitespace-pre-line">{{ $signsOfStability }}</p>
                @endif
            </div>
        </section>
        @endif

        {{-- ============================================================ --}}
        {{-- UNDERSTANDING YOUR DOG'S RESULTS (Static) --}}
        {{-- ============================================================ --}}
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Understanding Your Dog's Results</h2>
            </div>
            <div class="report-body">
                {{-- Body prose standardised to the reference (the "Direct Links"
                     section): text-gray-700 leading-relaxed at the base 16px. mb-5 gives
                     a clear gap before the explanations — the old mt-5 on the <dl> below
                     was a DEAD class (never compiled into report.css), so the intro and
                     the first "Diversity" heading were running together at 0px. --}}
                <p class="text-gray-700 leading-relaxed mb-5">This section explains the current state of your dog's microbiome, including how stable, diverse, and resilient it is &mdash; key factors that influence gut health and overall wellbeing.</p>

                {{-- What each of the three Microbiome Overview scores means. Copy is
                     shared with the PDF — see app/Support/ReportContent.php. The <dt>
                     titles are deliberate bold labels; only the <dd> body prose is
                     normalised to the reference. --}}
                <dl class="space-y-4">
                    @foreach(\App\Support\ReportContent::resultsExplanations() as $explanation)
                        <div>
                            <dt class="font-bold text-navy text-sm">{{ $explanation['title'] }}</dt>
                            <dd class="text-gray-700 leading-relaxed mt-1">{{ $explanation['text'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        {{-- ============================================================ --}}
        {{-- 3. MICROBIOME OVERVIEW --}}
        {{-- ============================================================ --}}
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Microbiome Overview</h2>
            </div>
            <div class="report-body">
                @php
                    // Band cutoffs + labels come from ONE place (App\Support\ReportContent);
                    // this view only maps the semantic tone to its Tailwind palette.
                    $toneText = ['bad' => 'text-red-600', 'warn' => 'text-amber-600', 'good' => 'text-green-600'];
                    $toneBg = ['bad' => 'bg-red-50 border-red-300', 'warn' => 'bg-amber-50 border-amber-300', 'good' => 'bg-green-50 border-green-300'];

                    $ds = $report->diversity_score ?? 0;
                    $dsBand = \App\Support\ReportContent::diversityBand($ds);
                    $dsLabel = $dsBand['label']; $dsColor = $toneText[$dsBand['tone']]; $dsBg = $toneBg[$dsBand['tone']];

                    $sr = $report->species_richness ?? 0;
                    $srBand = \App\Support\ReportContent::richnessBand($sr);
                    $srLabel = $srBand['label']; $srColor = $toneText[$srBand['tone']]; $srBg = $toneBg[$srBand['tone']];

                    $dyb = $report->dysbiosis_score ?? 0;
                    $dybBand = \App\Support\ReportContent::dysbiosisBand($dyb);
                    $dybLabel = $dybBand['label']; $dybColor = $toneText[$dybBand['tone']]; $dybBg = $toneBg[$dybBand['tone']];
                @endphp

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    {{-- Diversity Score --}}
                    <div class="border-2 rounded-2xl p-6 text-center lift {{ $dsBg }}">
                        <p class="text-sm font-semibold text-gray-500 mb-2">Diversity Score</p>
                        <p class="text-4xl font-bold {{ $dsColor }}">{{ $ds }}</p>
                        <p class="text-sm font-semibold mt-1 {{ $dsColor }}">{{ $dsLabel }}</p>
                        <div class="mt-3 text-xs text-gray-500 space-y-0.5">
                            @foreach(\App\Support\ReportContent::diversityLegend() as $b)
                                <p><span class="{{ $toneText[$b['tone']] }} font-semibold">{{ $b['label'] }}</span> {{ $b['range'] }}</p>
                            @endforeach
                        </div>
                    </div>

                    {{-- Species Richness --}}
                    <div class="border-2 rounded-2xl p-6 text-center lift {{ $srBg }}">
                        <p class="text-sm font-semibold text-gray-500 mb-2">Species Richness</p>
                        <p class="text-4xl font-bold {{ $srColor }}">{{ $sr }}</p>
                        <p class="text-sm font-semibold mt-1 {{ $srColor }}">{{ $srLabel }}</p>
                        <div class="mt-3 text-xs text-gray-500 space-y-0.5">
                            @foreach(\App\Support\ReportContent::richnessLegend() as $b)
                                <p><span class="{{ $toneText[$b['tone']] }} font-semibold">{{ $b['label'] }}</span> {{ $b['range'] }}</p>
                            @endforeach
                        </div>
                    </div>

                    {{-- Dysbiosis Pattern Score --}}
                    <div class="border-2 rounded-2xl p-6 text-center lift {{ $dybBg }}">
                        <p class="text-sm font-semibold text-gray-500 mb-2">Dysbiosis Pattern Score</p>
                        <p class="text-4xl font-bold {{ $dybColor }}">{{ $dyb }}</p>
                        <p class="text-sm font-semibold mt-1 {{ $dybColor }}">{{ $dybLabel }}</p>
                        <div class="mt-3 text-xs text-gray-500 space-y-0.5">
                            @foreach(\App\Support\ReportContent::dysbiosisLegend() as $b)
                                <p><span class="{{ $toneText[$b['tone']] }} font-semibold">{{ $b['label'] }}</span> {{ $b['range'] }}</p>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Diversity Gradient Slider --}}
                <div class="mt-8 border-t border-gray-100 pt-6">
                    <div class="max-w-2xl mx-auto">
                        <div class="text-center mb-5">
                            <p class="text-sm font-semibold text-gray-500 uppercase tracking-wide">Diversity Score</p>
                            <p class="text-5xl font-extrabold {{ $dsColor }} mt-1">{{ $ds }}</p>
                            <p class="text-base font-bold {{ $dsColor }} mt-1">{{ $dsLabel }}</p>
                        </div>
                        @php
                            // Map score 0–4 to 0–100%
                            $dsPercent = min(max(($ds / 4) * 100, 0), 100);
                        @endphp
                        <div class="relative h-8 rounded-full overflow-hidden shadow-inner" style="background: linear-gradient(to right, #ef4444 0%, #ef4444 47.5%, #f59e0b 47.5%, #f59e0b 62.5%, #22c55e 62.5%, #22c55e 100%);">
                            {{-- Needle marker --}}
                            <div class="absolute top-0 h-full" style="left: {{ $dsPercent }}%;">
                                <div class="relative -translate-x-1/2 h-full flex items-center justify-center" style="width: 6px;">
                                    <div class="w-1.5 bg-navy rounded-full shadow-lg" style="height: calc(100% + 8px);"></div>
                                </div>
                            </div>
                            <div class="absolute -top-8" style="left: {{ $dsPercent }}%;">
                                <div class="relative -translate-x-1/2 bg-navy text-white text-sm font-bold px-2.5 py-1 rounded shadow">{{ $ds }}</div>
                            </div>
                        </div>
                        {{-- Band labels --}}
                        @php $dLow = \App\Support\ReportContent::num(\App\Support\ReportContent::DIVERSITY_LOW_MAX); $dHigh = \App\Support\ReportContent::num(\App\Support\ReportContent::diversityHighMin()); @endphp
                        <div class="slider-band-labels flex justify-between mt-2.5 text-sm text-gray-500">
                            <span class="text-red-600 font-bold">Low (&lt;{{ $dLow }})</span>
                            <span class="text-amber-600 font-bold">Medium ({{ $dLow }}–{{ $dHigh }})</span>
                            <span class="text-green-600 font-bold">High (&gt;{{ $dHigh }})</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============================================================ --}}
        {{-- 4. YOUR DOG VS HEALTHY MICROBIOME --}}
        {{-- ============================================================ --}}
        @if(count($phylumData) > 0)
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Your Dog vs Healthy Microbiome</h2>
            </div>
            <div class="report-body space-y-6">
                {{-- How to read these charts (Carol's explainer, verbatim). --}}
                <div>
                    <h3 class="font-bold text-navy text-base mb-2">How to read these charts</h3>
                    <p class="text-gray-700 leading-relaxed">The Healthy Dog pie chart shows the average relative abundance of each bacterial phylum found across our reference group of 200 healthy dogs. This is a comparison profile, not a set of targets or scoring cut-offs. Individual healthy dogs naturally vary, so your dog's microbiome does not need to match the healthy-dog pie chart exactly.</p>
                    <p class="text-gray-700 leading-relaxed mt-3">The phylum pages later in the report use separate low, optimal and high thresholds to assess each bacterial group. This means a result may differ from the healthy-dog average while still remaining within a commonly observed range.</p>
                    <p class="text-gray-700 leading-relaxed mt-3">The pie charts provide an overall comparison. The later results pages and Veterinary Summary explain which findings are most relevant to your dog.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 sm:gap-8">
                    <div class="text-center chart-frame lift">
                        <h3 class="font-bold text-navy mb-4">Healthy Dog</h3>
                        <div class="relative mx-auto" style="max-width: 300px;">
                            <canvas id="healthyPieChart"></canvas>
                        </div>
                        <p class="text-gray-700 leading-relaxed text-sm mt-4"><b class="text-navy">Reference average:</b> Based on the mean microbiome profile of 200 healthy dogs. This is a comparison figure, not an individual target.</p>
                    </div>
                    <div class="text-center chart-frame lift">
                        <h3 class="font-bold text-navy mb-4">Your Dog</h3>
                        <div class="relative mx-auto" style="max-width: 300px;">
                            <canvas id="yourDogPieChart"></canvas>
                        </div>
                        <p class="text-gray-700 leading-relaxed text-sm mt-4"><b class="text-navy">Your dog's profile:</b> The measured relative abundance of each phylum in this sample.</p>
                    </div>
                </div>

                {{-- Phylum Distribution Donut --}}
                <div class="mt-8 border-t border-gray-100 pt-8">
                    <h3 class="font-bold text-navy mb-4 text-center">Phylum Distribution</h3>
                    <div class="chart-frame flex flex-col md:flex-row items-center justify-center gap-8">
                        {{-- Fluid square: caps at 280px but shrinks to fit the column
                             on narrow screens (no fixed 280px overflow). Chart.js keeps
                             it square via maintainAspectRatio + the 1/1 aspect-ratio. --}}
                        <div class="relative mx-auto" style="width: 100%; max-width: 280px; aspect-ratio: 1 / 1;">
                            <canvas id="phylumDonutChart"></canvas>
                        </div>
                        <div id="phylumDonutLegend" class="space-y-2 text-sm"></div>
                    </div>
                </div>
            </div>
        </section>
        @endif

        {{-- ============================================================ --}}
        {{-- 5. MICROBIOME CLASSIFICATION --}}
        {{-- ============================================================ --}}
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Microbiome Classification</h2>
            </div>
            <div class="report-body space-y-6">
                @php
                    $classification = $report->microbiome_classification ?? 'Unknown';
                    $classCards = [
                        [
                            'name' => 'Stable',
                            'color' => 'green',
                            'border' => 'border-green-400',
                            'bg' => 'bg-green-50',
                            'text' => 'text-green-700',
                            'glow' => 'ring-4 ring-green-300 shadow-lg shadow-green-200',
                            'desc' => 'Core bacteria present at healthy levels',
                        ],
                        [
                            'name' => 'Imbalanced',
                            'color' => 'amber',
                            'border' => 'border-amber-400',
                            'bg' => 'bg-amber-50',
                            'text' => 'text-amber-700',
                            'glow' => 'ring-4 ring-amber-300 shadow-lg shadow-amber-200',
                            'desc' => 'Core bacteria present but at levels that may impact gut health',
                        ],
                        [
                            'name' => 'Imbalanced & Depleted',
                            'color' => 'red',
                            'border' => 'border-red-400',
                            'bg' => 'bg-red-50',
                            'text' => 'text-red-700',
                            'glow' => 'ring-4 ring-red-300 shadow-lg shadow-red-200',
                            'desc' => 'Key beneficial bacteria low or missing',
                        ],
                    ];
                @endphp

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    @foreach($classCards as $card)
                        @php
                            $isActive = $classification === $card['name'];
                            $classes = "border-2 rounded-2xl p-5 text-center transition-all {$card['border']} {$card['bg']}";
                            if ($isActive) $classes .= " {$card['glow']}";
                            else $classes .= " opacity-50";
                        @endphp
                        <div class="{{ $classes }}">
                            <h3 class="font-bold text-lg {{ $card['text'] }}">{{ $card['name'] }}</h3>
                            <p class="text-sm {{ $card['text'] }}/80 mt-1">{{ $card['desc'] }}</p>
                        </div>
                    @endforeach
                </div>

                @php
                    $activeCard = collect($classCards)->firstWhere('name', $classification);
                @endphp
                @if($activeCard)
                    <div class="border-2 {{ $activeCard['border'] }} {{ $activeCard['bg'] }} rounded-2xl p-5 text-center">
                        <p class="text-sm text-gray-600">Your Dog's Classification:</p>
                        <p class="text-2xl font-bold {{ $activeCard['text'] }} mt-1">{{ $classification }}</p>
                        <p class="text-sm {{ $activeCard['text'] }}/80 mt-1">{{ $activeCard['desc'] }}</p>
                    </div>
                @endif
            </div>
        </section>

        {{-- ============================================================ --}}
        {{-- 6. KEY MICROBES --}}
        {{-- ============================================================ --}}
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Key Microbes</h2>
            </div>
            <div class="report-body space-y-8">
                @php
                    // Shared with the PDF — see app/Support/ReportContent.php.
                    $microbes = \App\Support\ReportContent::keyMicrobes($report);
                @endphp

                @foreach($microbes as $index => $microbe)
                    <div class="border border-gray-200 rounded-2xl p-6 space-y-4 lift">
                        <h3 class="text-lg font-bold text-navy">{{ $microbe['name'] }}</h3>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <h4 class="text-sm font-bold text-navy mb-1">Key Functions</h4>
                                <ul class="text-sm text-gray-700 space-y-1 list-disc list-inside">
                                    @foreach($microbe['functions'] as $fn)
                                        <li>{{ $fn }}</li>
                                    @endforeach
                                </ul>
                            </div>
                            <div>
                                <h4 class="text-sm font-bold text-navy mb-1">Key Considerations</h4>
                                <ul class="text-sm text-gray-700 space-y-1 list-disc list-inside">
                                    @foreach($microbe['considerations'] as $con)
                                        <li>{{ $con }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>

                        @if($microbe['interpretation'])
                            <p class="text-gray-700 leading-relaxed">{{ $microbe['interpretation'] }}</p>
                        @endif

                        <div class="chart-frame relative" style="height: 232px;">
                            <canvas id="microbeChart{{ $index }}"></canvas>
                        </div>

                        <div class="bg-light-blue border-l-4 border-teal rounded-lg px-4 py-2.5">
                            <p class="text-xs text-navy italic">See Veterinary Summary for clinical interpretation and recommendations.</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- ============================================================ --}}
        {{-- DIRECT LINKS BETWEEN MICROBES AND HEALTH/DISEASE (Static) --}}
        {{-- ============================================================ --}}
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Direct Links Between Microbes and Health/Disease</h2>
            </div>
            <div class="report-body">
                <p class="text-gray-700 leading-relaxed">The following microbial patterns have been associated with specific health outcomes in dogs. These links provide insight into potential risks and underlying imbalances within your dog's gut microbiome.</p>
            </div>
        </section>

        {{-- ============================================================ --}}
        {{-- 7. HEALTH INSIGHTS --}}
        {{-- ============================================================ --}}
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Microbiome-Driven Health Insights</h2>
            </div>
            <div class="report-body">
                @php
                    // Stage 3: all six insights render CONSISTENTLY as colour-coded
                    // cards. Each carries its computed band, the client's fixed
                    // comment for that band, and its good/bad DIRECTION — sourced from
                    // ReportContent::healthInsights() (override-aware, shared with the
                    // PDF). The old gut-wall gauge and its Low/Target/High legend are
                    // removed per the client's request.
                    $insights = \App\Support\ReportContent::healthInsights($report);
                @endphp

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($insights as $insight)
                        @php
                            // Colour is driven PURELY by the stored direction (Stage 2
                            // tone): favourable band green, concern red, middle amber.
                            // Per-insight, so Gas & Digestive's LOW (tone 'good') shows
                            // GREEN, not red. An overridden score flows through here too.
                            $tone = $insight['tone'] ?? null;
                            [$badgeBg, $badgeText] = match ($tone) {
                                'good' => ['bg-green-500', 'text-white'],
                                'warn' => ['bg-amber-500', 'text-white'],
                                'bad'  => ['bg-red-500', 'text-white'],
                                default => ['bg-gray-100', 'text-gray-500'],
                            };
                            // Reader-facing heading (Carol's wording); falls back to the
                            // structural label. Colour above still keys off the tone.
                            $label = ($insight['display_label'] ?? $insight['label']) ?: 'N/A';
                        @endphp
                        <div class="border border-gray-200 rounded-2xl p-5 flex flex-col lift">
                            <div class="flex items-start justify-between gap-4">
                                <div class="flex-1">
                                    <h3 class="font-bold text-navy">{{ $insight['title'] }}</h3>
                                    <p class="text-sm text-gray-500 mt-1">{{ $insight['desc'] }}</p>
                                </div>
                                <span class="shrink-0 inline-block px-3 py-1 rounded-full text-sm font-bold {{ $badgeText }} {{ $badgeBg }}">
                                    {{ $label }}
                                </span>
                            </div>
                            {{-- The measured driver value behind this assessment (the SAME
                                 value the band was computed from), so genus figures like
                                 Blautia / Escherichia-Shigella are locatable, not prose-only.
                                 Omitted entirely when the value is 0 / absent (never "0%"). --}}
                            @if(($insight['value'] ?? 0) > 0 && filled($insight['driver'] ?? null))
                                <p class="text-sm text-gray-700 mt-2"><span class="font-bold text-navy">Measured:</span> {{ $insight['driver'] }} {{ \App\Support\ReportContent::num($insight['value']) }}%</p>
                            @endif
                            @if(!empty($insight['comment']))
                                <p class="text-gray-700 mt-3 leading-relaxed">{{ $insight['comment'] }}</p>
                            @endif
                            {{-- Behaviour & Mood ONLY, and ONLY in its HIGH (excess) state.
                                 Gated on the card's own authoritative status ($insight['label']
                                 === 'High', the structural band) — no new threshold, so this
                                 line and the card's own state can never disagree. Null/other
                                 states (Target/Low/missing) never show it. The 18.6% is the
                                 client's literal display text, not a cutoff. --}}
                            @if(($insight['field'] ?? null) === 'score_behaviour_mood' && ($insight['label'] ?? null) === 'High')
                                <p class="text-gray-700 mt-3 leading-relaxed">Excess Firmicutes (healthy avg: 18.6%) disrupt the gut-brain axis by increasing harmful species</p>
                            @endif
                            @if(!empty($insight['shared_note']))
                                <p class="text-xs text-gray-500 mt-3 pt-3 border-t border-gray-100 italic">{{ $insight['shared_note'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ============================================================ --}}
        {{-- 8. RECOMMENDED NEXT STEPS (phased plan) --}}
        {{-- The whole commercial plan/subscribe pitch (subscribe box, phase strip,
             plan intro, product cards, closing nudge, nutritionist CTA). Staff can
             hide it per report via hide_subscribe (retests / already-on-programme).
             The clinical FINDINGS live in the sections ABOVE and are never hidden. --}}
        {{-- ============================================================ --}}
        @if(! $report->hide_subscribe && $report->plan_id && $report->steps->isNotEmpty())
        @php
            // Existing accessor reused from the hero card; fallback keeps the
            // templated sentences readable when no pet name is set.
            $petName = $report->petField('name') ?: 'your dog';

            // Global master switch — blank falls back to ON (sensible default).
            $subsGlobalRaw = \App\Models\Setting::get(\App\Models\Setting::SUBSCRIPTIONS_ENABLED);
            $subsGloballyEnabled = blank($subsGlobalRaw) ? true : filter_var($subsGlobalRaw, FILTER_VALIDATE_BOOLEAN);

            // Frozen subscribe-panel data (captured at "Apply plan" time).
            // The global switch can force every plan's subscribe blocks off.
            $snapshot = $report->subscription_snapshot ?? [];
            $subAvailable = $subsGloballyEnabled && (bool) data_get($snapshot, 'available', false);
            $subPrice = data_get($snapshot, 'price');
            // Full (pre-subscription) price, shown struck through to convey the saving.
            $subFullPrice = data_get($snapshot, 'full_price');
            $subBilling = data_get($snapshot, 'billing_note');
            $subUrl = data_get($snapshot, 'url');
            $subIncludes = data_get($snapshot, 'includes', []);
            $planName = $report->plan?->name;

            // Subscribe goes through the interstitial, which redirects to the report's
            // RESOLVED checkout url — the variant-or-base url frozen on the report
            // (subscription_snapshot['url']), with the live plan url as fallback for
            // pre-Stage-3 reports (Report::checkoutUrl()). CTA shows only when the
            // live plan is enabled and a checkout url resolves; otherwise "coming soon".
            $subscribeReady = $report->plan && $report->plan->enabled && filled($report->checkoutUrl());
            // UTM-tagged link INTO the subscribe interstitial (the final Loop
            // checkout URL is left clean — see subscribe.blade.php). Token is in the
            // path, UTMs in the query, so route resolution is unaffected.
            $subscribeHref = $subscribeReady
                ? \App\Support\Utm::report(route('report.subscribe', ['token' => $report->public_token]), 'subscribe', 'subscribe_cta')
                : null;

            // Saving message now lives in the billing note. Show a badge ONLY
            // when an explicit saving_label was snapshotted — no computed "Save £X".
            $savingLine = filled(data_get($snapshot, 'saving_label')) ? data_get($snapshot, 'saving_label') : null;
        @endphp
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Recommended Next Steps</h2>
            </div>
            <div class="report-body space-y-8">

                {{-- Retest plan-change line: one factual comparison of the original
                     report's plan to this retest's. Null (omitted) for a non-retest or
                     when either plan can't be resolved. Inline-styled like the plan body
                     text (report.css is purged — step-6 convention). --}}
                {{-- Suppressed for a subscriber retest: it would name the customer's
                     previous plan, which we never do for an existing subscriber. --}}
                @php $planChangeLine = $report->subscriberRetest() ? null : $report->planChangeLine(); @endphp
                @if(filled($planChangeLine))
                    <p class="text-sm" style="color:#55505A; font-weight:600; margin:0;">{{ $planChangeLine }}</p>
                @endif

                {{-- Biome Balance reassurance box — shown for a Biome Balance package
                     customer (the PET-level biome_balance flag), INDEPENDENT of the
                     no-commerce pricing toggle. Reassures the customer that the plan
                     below is already part of their programme, so nothing needs buying
                     separately. --}}
                @if($report->pet?->biome_balance)
                {{-- Card: light-green fill + indigo (#4654A4) left accent bar matching the
                     step-header bar; radius 14px (the product-card radius) and the subscribe
                     panel's shadow. Pill, heading and body reuse the subscribe panel's styles. --}}
                <div style="background:#F4FAF6; border:1px solid #DCEBE2; border-left:4px solid #4654A4; border-radius:14px; box-shadow:0 8px 24px rgba(48,28,71,.06); padding:22px 24px;">
                    {{-- "Included programme" pill — green, same geometry as the subscribe
                         panel's "Recommended" pill. --}}
                    <span style="display:inline-flex; align-items:center; gap:5px; background:#E7F3EC; color:#2F8F5B; font-size:11px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; padding:4px 11px; border-radius:999px;"><span aria-hidden="true" style="font-weight:700;">&checkmark;</span>Included programme</span>
                    {{-- Heading — matches the subscribe panel heading exactly (22px / 700 / navy). --}}
                    <h3 class="text-navy" style="font-size:22px; font-weight:700; margin:13px 0 8px; line-height:1.2;">Your Biome Balance Programme</h3>
                    {{-- Body — matches the subscribe panel body (text-sm / #55505A). --}}
                    <p class="text-sm" style="color:#55505A; margin:0 0 16px;">As part of your Biome Balance programme, your recommended supplements are already included in your package.</p>
                    <p class="text-sm" style="color:#55505A; margin:0 0 16px;">The protocol outlined below, including your supplements and your follow-up microbiome test kit, will be sent to you automatically. There is no need to purchase any of these products separately.</p>
                    <p class="text-sm" style="color:#55505A; margin:0;">We will also contact you shortly to arrange your one-to-one consultation with our microbiologist, Dr Carol Hughes, to discuss your results and recommended plan.</p>
                </div>
                @endif

                {{-- Subscriber upgrade card — a pet already on a subscription
                     (pets.is_subscriber), on a retest, whose recommended plan differs
                     from the original (or the original plan is unknown). Replaces the
                     "subscribe now" push (no second subscription): we invite them to
                     upgrade the plan they're already on. NEVER for a Biome Balance pet
                     (they keep their programme box above) nor when the plan is unchanged
                     (then nothing shows). The body never names the old plan. --}}
                @if($report->isSubscriberUpgrade())
                <div style="border:1px solid #E3F0FF; border-radius:18px; overflow:hidden; background:#FAF8FF; display:flex; flex-wrap:wrap; box-shadow:0 8px 24px rgba(48,28,71,.06);">
                    <div class="sub-panel__info" style="flex:0 1 65%; min-width:300px; padding:26px 28px;">
                        <span style="display:inline-block; background:#4654A4; color:#fff; font-size:11px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; padding:4px 11px; border-radius:999px;">Recommended update</span>
                        <h3 class="text-navy" style="font-size:22px; font-weight:700; margin:13px 0 8px; line-height:1.2;">A better plan for {{ $petName }}</h3>
                        <p class="text-sm" style="color:#55505A; margin:0 0 16px;">{{ $petName }}'s latest results point to a protocol that suits them better now. As you're already subscribed with us, there's no need to start a new subscription — we can switch you over. Request the update below and we'll take care of the change for you.</p>
                        <p style="font-size:13px; color:#55505A; margin:0;">Same simple {{ filled($subPrice) ? $subPrice.' ' : '' }}subscription. Pause or cancel anytime.</p>
                    </div>
                    <div class="bg-navy text-white sub-panel__price" style="flex:0 1 35%; min-width:240px; padding:28px 26px; display:flex; flex-direction:column; justify-content:center; align-items:center; text-align:center;">
                        @if(filled($subPrice))
                            <div style="font-size:28px; font-weight:700; line-height:1;">{{ $subPrice }}</div>
                            <div style="font-size:13px; color:rgba(255,255,255,.65); margin:6px 0 16px;">your current subscription</div>
                        @endif
                        @if($report->upgrade_requested_at)
                            {{-- Already requested (persisted) — show the confirmation, no button. --}}
                            <div style="width:100%; text-align:center; font-weight:600; font-size:15px; padding:13px 18px; border-radius:9px; background:rgba(255,255,255,.14); color:#fff;">Request received, we'll be in touch</div>
                        @else
                            <form method="POST" action="{{ route('report.request-upgrade', ['token' => $report->public_token]) }}" style="width:100%; margin:0;">
                                @csrf
                                <button type="submit" class="bg-teal hover:bg-teal/90 text-white" style="display:block; width:100%; text-align:center; font-weight:600; font-size:15px; border:0; cursor:pointer; padding:13px 18px; border-radius:9px;">Request this upgrade</button>
                            </form>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Subscribe panel — only when the plan's subscription is available AND
                     this isn't a no-commerce (hide_commerce) report, and the pet isn't an
                     existing subscriber on a retest (they get the upgrade card, or nothing
                     when the plan is unchanged — never a second "subscribe now"). --}}
                @if($subAvailable && ! $report->hide_commerce && ! $report->subscriberRetest())
                <div style="border:1px solid #E3F0FF; border-radius:18px; overflow:hidden; background:#FAF8FF; display:flex; flex-wrap:wrap; box-shadow:0 8px 24px rgba(48,28,71,.06);">
                    <div class="sub-panel__info" style="flex:0 1 65%; min-width:300px; padding:26px 28px;">
                        <span style="display:inline-block; background:#4654A4; color:#fff; font-size:11px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; padding:4px 11px; border-radius:999px;">Recommended</span>
                        <h3 class="text-navy" style="font-size:22px; font-weight:700; margin:13px 0 8px; line-height:1.2;">Subscribe to the {{ $planName ?: 'plan' }}{{ $planName ? ' plan' : '' }}</h3>
                        <p class="text-sm" style="color:#55505A; margin:0 0 16px;">One subscription runs the whole protocol for {{ $petName }}, and the products change automatically as each phase begins.</p>
                        @if(!empty($subIncludes))
                            <ul style="list-style:none; margin:0; padding:0;">
                                @foreach($subIncludes as $inc)
                                    <li style="font-size:14px; padding:5px 0 5px 24px; position:relative;">
                                        <span style="position:absolute; left:0; top:9px; width:12px; height:12px; border-radius:50%; background:#4654A4;"></span>
                                        <b class="text-navy">{{ data_get($inc, 'name') }}</b>@if(! is_null(data_get($inc, 'price'))) <span style="color:#7a7580;">— £{{ number_format((float) data_get($inc, 'price'), 2) }} individually</span>@endif
                                    </li>
                                @endforeach
                            </ul>
                            {{-- Make the relationship explicit: the individual prices above
                                 are all covered by the one monthly subscription (derived from
                                 the frozen snapshot — $subPrice / $savingLine). --}}
                            @if(filled($subPrice))
                                <p style="font-size:12.5px; color:#55505A; margin:12px 0 0; line-height:1.5;">All included in the <b class="text-navy">{{ $subPrice }}</b> subscription{{ $savingLine ? ' — '.$savingLine.' vs buying each separately' : '' }}, not {{ count($subIncludes) }} × the individual price.</p>
                            @endif
                        @endif
                        <p style="font-size:13px; color:#55505A; margin:14px 0 0;">Pause or cancel anytime.</p>
                    </div>
                    <div class="bg-navy text-white sub-panel__price" style="flex:0 1 35%; min-width:240px; padding:28px 26px; display:flex; flex-direction:column; justify-content:center; align-items:center; text-align:center;">
                        @if(filled($subFullPrice))
                            <div style="font-size:15px; font-weight:600; color:rgba(255,255,255,.5); text-decoration:line-through; line-height:1;">{{ $subFullPrice }}</div>
                        @endif
                        @if(filled($subPrice))
                            <div style="font-size:28px; font-weight:700; line-height:1; margin-top:{{ filled($subFullPrice) ? '4px' : '0' }};">{{ $subPrice }}</div>
                        @endif
                        @if(filled($subBilling))
                            <div style="font-size:13px; color:rgba(255,255,255,.65); margin:6px 0 14px;">{{ $subBilling }}</div>
                        @endif
                        @if($savingLine)
                            <div style="background:#4654A4; color:#fff; font-size:12px; font-weight:700; padding:3px 12px; border-radius:999px; margin-bottom:14px;">{{ $savingLine }}</div>
                        @endif
                        @if(filled($subscribeHref))
                            <a href="{{ $subscribeHref }}" class="bg-teal hover:bg-teal/90 text-white" style="display:block; width:100%; text-align:center; font-weight:600; font-size:15px; text-decoration:none; padding:13px 18px; border-radius:9px;">Subscribe to plan</a>
                        @else
                            <span aria-disabled="true" style="display:block; width:100%; text-align:center; font-weight:600; font-size:15px; padding:13px 18px; border-radius:9px; background:rgba(255,255,255,.18); color:rgba(255,255,255,.7); cursor:not-allowed;">Subscribe - link coming soon</span>
                        @endif
                        <p style="font-size:12px; color:rgba(255,255,255,.6); margin:12px 0 0; text-align:center;">or buy each product individually below</p>
                    </div>
                </div>
                @endif

                {{-- Your plan at a glance — phase strip from the steps' stage labels --}}
                <div>
                    <h3 style="font-size:12px; letter-spacing:.06em; text-transform:uppercase; color:#55505A; font-weight:600; margin:0 0 14px;">Your plan at a glance</h3>
                    <div class="phase-strip" style="display:flex; gap:8px; flex-wrap:wrap;">
                        @foreach($report->steps as $step)
                            @php
                                $stage = $step->stage_label ?? '';
                                $parts = array_values(array_filter(array_map('trim', preg_split('/·/u', $stage))));
                                $phTag = $parts[0] ?? ('Step ' . $loop->iteration);
                                $phWhen = count($parts) > 1 ? implode(' · ', array_slice($parts, 1)) : '';
                                if ($step->type === 'product') {
                                    $phName = optional($step->products->first()?->catalogProduct)->name ?: $step->title;
                                } else {
                                    $phName = trim(preg_replace('/^Step\s*\d+\s*:\s*/i', '', $step->title));
                                }
                                $phName = preg_replace('/^PetBiome\s+/i', '', $phName);
                                $border = '#4654A4'; $phBg = '#FAF8FF';
                                if (stripos($stage, 'Checkpoint') !== false || stripos($step->title, 'Retest') !== false) {
                                    $border = '#c98a1f'; $phBg = '#fdf8ef';
                                } elseif (stripos($phName, 'Maintenance') !== false) {
                                    $border = '#4a9e3b';
                                } elseif ($loop->first) {
                                    $border = '#4F4065';
                                }
                            @endphp
                            <div style="flex:1; min-width:130px; border-radius:10px; padding:12px 14px; border:1px solid #e3e9ef; border-top:3px solid {{ $border }}; background:{{ $phBg }};">
                                <div style="font-size:11px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:#55505A;">{{ $phTag }}</div>
                                <div class="text-navy" style="font-weight:600; font-size:14px; margin-top:3px;">{{ $phName }}</div>
                                @if(filled($phWhen))
                                    <div style="font-size:12px; color:#55505A; margin-top:2px;">{{ $phWhen }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Lead: AI-generated plan intro, with the static copy as fallback --}}
                @if(filled($report->plan_intro))
                    <div style="background:#FAF8FF; border:1px solid #E3F0FF; border-radius:12px; padding:18px 20px;">
                        <h3 class="text-navy" style="font-size:16px; font-weight:600; margin:0 0 6px;">Where to focus first</h3>
                        <p class="text-sm" style="color:#55505A; margin:0; line-height:1.6;">{{ $report->plan_intro }}</p>
                    </div>
                @else
                    <div class="text-center max-w-3xl mx-auto">
                        <h3 class="text-xl font-bold text-navy mb-3">Balance the Gut Microbiome</h3>
                        <p class="text-gray-700 leading-relaxed">Gut dysbiosis can manifest in a variety of physical conditions and symptoms. Restoring balance within the microbiome has the potential to enhance {{ $petName }}'s overall well-being. Below you will find interventions tailored to {{ $petName }}'s microbiome data.</p>
                    </div>
                @endif

                @if($report->recommendsDietReview())
                    {{-- Nutritionist recommendation sits BETWEEN the "Where to focus first"
                         intro and the first step box — after the intro, before Step 1's card,
                         not inside any step. Same trigger + copy as before; the no-plan
                         fallback (below the section) still shows it when a qualifying report
                         has no plan/Phase 1, and the two stay mutually exclusive. --}}
                    @include('report.partials._diet-review')
                @endif

                {{-- The full protocol — stepped cards --}}
                <div class="space-y-6">
                    @foreach($report->steps as $step)
                        <div>
                            <div style="background:#FAF8FF; border:1px solid #e3e9ef; border-left:4px solid #4654A4; border-radius:10px; padding:13px 18px;">
                                <div class="text-navy" style="font-weight:600; font-size:17px;">{{ $step->title }}</div>
                                @if(filled($step->stage_label))
                                    <div style="font-size:12px; color:#55505A; margin-top:2px; letter-spacing:.03em;">{{ $step->stage_label }}</div>
                                @endif
                            </div>

                            @if($step->type === 'prose')
                                <div style="padding:14px 4px 0;">
                                    @if(filled($step->body))
                                        <p class="text-sm" style="color:#55505A; margin:0 0 12px; line-height:1.6;">{{ $step->body }}</p>
                                    @endif
                                    @if(filled($step->tip))
                                        <div style="background:#FAF8FF; border:1px solid #E3F0FF; border-radius:10px; padding:14px 16px; font-size:14px; color:#301C47;"><b style="color:#301C47;">Tip:</b> {{ $step->tip }}</div>
                                    @endif
                                </div>
                            @else
                                <div style="display:flex; flex-direction:column; gap:16px; margin-top:16px;">
                                    @foreach($step->products as $product)
                                        @php
                                            $catalog = $product->catalogProduct;
                                            $buyLabel = 'Buy individually' . (! is_null($catalog?->price) ? ' · £' . number_format($catalog->price, 0) : '');

                                            // Optional add-ons with a configured subscription discount show a
                                            // line DERIVED from the catalog product's OWN price + discount.
                                            // No discount configured ⇒ no line (the plain price above still
                                            // shows), so a product can never display a price that isn't its own.
                                            $subDiscounted = $product->inclusion === 'optional' ? $catalog?->discountedPrice() : null;

                                            // INCLUDED subscription products get the flat, subscription-wide
                                            // loyalty rate (Setting::subscriptionDiscountPercent, default 15%),
                                            // computed PER PRODUCT from its own price so each card shows its own
                                            // figure (e.g. Gut Renew £130 → £110.50; £35 products → £29.75) —
                                            // not the whole-plan flat string. Optional add-ons keep their OWN
                                            // per-product rate above (unchanged).
                                            $subRate = \App\Models\Setting::subscriptionDiscountPercent();
                                            $includedDiscounted = $product->inclusion !== 'optional'
                                                ? $catalog?->discountedPriceAt($subRate)
                                                : null;
                                        @endphp
                                        <div class="lift plan-product" style="display:flex; flex-wrap:wrap; gap:20px; padding:20px; border:1px solid #e3e9ef; border-radius:14px; background:#fff; box-shadow:0 1px 2px rgba(48,28,71,.06),0 8px 24px rgba(48,28,71,.06);">
                                            @if($catalog?->image_path)
                                                <div class="plan-product__thumb" style="flex:0 0 140px; width:140px; height:140px; border-radius:10px; border:1px solid #e3e9ef; overflow:hidden; background:#f0f4f8;">
                                                    <img src="{{ $catalog->image_path }}" alt="{{ $catalog->name }}" style="width:100%; height:100%; object-fit:cover; display:block;">
                                                </div>
                                            @else
                                                <div class="plan-product__thumb" style="flex:0 0 140px; width:140px; height:140px; border-radius:10px; background:#E3F0FF; display:flex; align-items:center; justify-content:center;">
                                                    <div class="bg-navy" style="width:56px; height:56px; border-radius:9999px; display:flex; align-items:center; justify-content:center;">
                                                        <span class="text-white" style="font-size:24px; font-weight:700;">{{ strtoupper(substr($catalog?->name ?: '?', 0, 1)) }}</span>
                                                    </div>
                                                </div>
                                            @endif
                                            <div style="flex:1; min-width:0;">
                                                @if($report->pet?->biome_balance && $catalog?->bb_excluded)
                                                    {{-- BB-excluded add-on: name + an amber "Available as an add-on"
                                                         pill (plus icon) at the top of the card. Card itself stays
                                                         neutral, same as included products. --}}
                                                    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                                        <h4 class="text-navy" style="font-weight:600; font-size:18px; margin:0;">{{ $catalog?->name }}</h4>
                                                        <span style="display:inline-flex; align-items:center; gap:5px; background:#F6E4C2; color:#8a5a0c; font-size:11px; font-weight:600; padding:4px 11px; border-radius:999px;"><span aria-hidden="true" style="font-weight:700;">+</span>Available as an add-on</span>
                                                    </div>
                                                @else
                                                    <h4 class="text-navy" style="font-weight:600; font-size:18px; margin:0;">{{ $catalog?->name }}</h4>
                                                @endif
                                                @php
                                                    // Plan-included products (NOT optional add-ons) are covered by the
                                                    // monthly subscription. Each included product now shows its OWN
                                                    // discounted "on the plan" price (the flat loyalty rate applied
                                                    // per product — $includedDiscounted), not the whole-plan string.
                                                    $isPlanIncluded = $product->inclusion !== 'optional';
                                                @endphp
                                                @if(! $report->hide_commerce && ! is_null($catalog?->price))
                                                    @if($isPlanIncluded && $subAvailable && ! is_null($includedDiscounted))
                                                        {{-- Included subscription product: the ORIGINAL single-line
                                                             "£X individually · £Y / month on the subscription plan"
                                                             format — ONLY the "on the plan" figure changes, now showing
                                                             this product's OWN discounted price (catalog price × the flat
                                                             loyalty rate) instead of the plan's flat $subPrice string.
                                                             No struck price / "% off" note (that's the optional path). --}}
                                                        <div style="font-size:14px; color:#55505A; margin:2px 0 12px; line-height:1.5;"><b style="color:#55505A;">£{{ number_format($catalog->price, 2) }}</b> individually <span style="color:#4654A4; font-weight:600;">· £{{ number_format($includedDiscounted, 2) }} / month on the subscription plan</span></div>
                                                    @elseif(! is_null($subDiscounted))
                                                        {{-- Optional add-on with a subscription discount (e.g. the retest
                                                             kit): show the DISCOUNTED price prominently with the full price
                                                             as the struck-through "normally" was-price. Both DERIVED from
                                                             the catalog price + subscription_discount_percent — never
                                                             hardcoded, so they stay correct if the price/discount changes. --}}
                                                        <div style="margin:2px 0 12px; line-height:1.4;">
                                                            <span class="text-navy" style="font-size:22px; font-weight:800;">£{{ \App\Support\ReportContent::num($subDiscounted) }}</span>
                                                            <span style="font-size:14px; color:#9aa3ad; text-decoration:line-through; margin-left:8px;">normally £{{ \App\Support\ReportContent::num($catalog->price) }}</span>
                                                            <div style="font-size:13px; color:#4654A4; font-weight:600; margin-top:3px;">with the 6-month subscription discount ({{ $catalog->subscription_discount_percent }}% off)</div>
                                                        </div>
                                                    @else
                                                        <div style="font-size:14px; color:#55505A; margin:2px 0 12px; font-weight:500;"><b style="color:#55505A;">£{{ number_format($catalog->price, 2) }}</b></div>
                                                    @endif
                                                @endif
                                                @if(filled($product->dose))
                                                    <p class="text-sm" style="margin:5px 0;"><b class="text-navy">Dose:</b> {{ $product->dose }}</p>
                                                @endif
                                                @if(filled($product->duration))
                                                    <p class="text-sm" style="margin:5px 0;"><b class="text-navy">Duration:</b> {{ $product->duration }}</p>
                                                @endif
                                                @if(filled($product->quantity))
                                                    <p class="text-sm" style="margin:5px 0;"><b class="text-navy">Quantity:</b> {{ $product->quantity }}</p>
                                                @endif
                                                @if(filled($product->how_it_helps))
                                                    <p class="text-sm" style="margin:12px 0 0;"><b class="text-navy">How it will help {{ $petName }}:</b> {{ $product->how_it_helps }}</p>
                                                @endif
                                                {{-- The buy/tag affordance row. For a Biome Balance pet, a BB-excluded
                                                     product gets an "available separately" explainer box INSTEAD of the
                                                     tag row (the top-of-card pill carries the status) — this is BB
                                                     messaging, so it keys off the pet's biome_balance flag. Otherwise, in
                                                     no-commerce mode the OPTIONAL branch (buy link + "Optional add-on"
                                                     tag) is suppressed so there's no empty gap; the INCLUDED
                                                     "Included in plan" tag is plan info (not commerce) and still shows. --}}
                                                @if($report->pet?->biome_balance && $catalog?->bb_excluded)
                                                    {{-- Explainer box — mirrors the prose-step "Tip" callout geometry
                                                         (radius 10px, padding 14px 16px) in calm amber. --}}
                                                    <div style="margin-top:16px; background:#FBF4E6; border:1px solid #F0E2C4; border-radius:10px; padding:14px 16px; display:flex; align-items:flex-start; gap:10px;">
                                                        <span aria-hidden="true" style="flex:0 0 auto; width:18px; height:18px; border-radius:9999px; background:#8a5a0c; color:#fff; font-size:12px; font-weight:700; font-style:italic; line-height:18px; text-align:center;">i</span>
                                                        <span class="text-sm" style="color:#8a5a0c;">Not included in your Biome Balance package. Available separately if you'd like to add it.</span>
                                                    </div>
                                                @elseif(! ($product->inclusion === 'optional' && $report->hide_commerce))
                                                <div style="display:flex; align-items:center; gap:14px; margin-top:16px; flex-wrap:wrap;">
                                                    {{-- Push the subscription: only OPTIONAL add-ons (not in the plan,
                                                         e.g. the retest kit) get an individual buy button. Included
                                                         products show the tag only. --}}
                                                    @if($product->inclusion === 'optional')
                                                        @if($catalog?->url)
                                                            <a href="{{ $catalog->url }}" target="_blank" rel="noopener noreferrer" style="display:inline-block; background:#fff; color:#38427F; border:1.5px solid #4654A4; font-weight:600; font-size:14px; text-decoration:none; padding:9px 20px; border-radius:8px;">{{ $buyLabel }}</a>
                                                        @endif
                                                        <span style="font-size:12.5px; font-weight:600; color:#a06a14; display:inline-flex; align-items:center; gap:6px;"><span style="width:8px; height:8px; border-radius:50%; background:#d49a2a; display:inline-block;"></span>Optional add-on</span>
                                                    @else
                                                        <span style="font-size:12.5px; font-weight:600; color:#38427F; display:inline-flex; align-items:center; gap:6px;"><span style="width:8px; height:8px; border-radius:50%; background:#4654A4; display:inline-block;"></span>Included in plan</span>
                                                    @endif
                                                </div>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- Closing subscription nudge — only when the plan's subscription
                     is available (same condition as the top subscribe panel), this
                     isn't a no-commerce (hide_commerce) report, and the pet isn't an
                     existing subscriber on a retest (no second "subscribe now"). --}}
                @if($subAvailable && ! $report->hide_commerce && ! $report->subscriberRetest())
                <div class="bg-navy text-white" style="border-radius:18px; padding:28px 26px; text-align:center;">
                    <h3 style="font-size:18px; font-weight:700; margin:0 0 6px;">Ready to get started?</h3>
                    <p style="font-size:14px; color:rgba(255,255,255,.78); margin:0 auto 18px; max-width:48ch; line-height:1.6;">Subscribe to {{ $planName ?: 'your plan' }} and we'll handle the rest, with the right products, in the right order, delivered to your door.</p>
                    @if(filled($subscribeHref))
                        <a href="{{ $subscribeHref }}" class="bg-teal hover:bg-teal/90 text-white" style="display:inline-block; font-weight:600; font-size:15px; text-decoration:none; padding:13px 32px; border-radius:9px;">Subscribe</a>
                    @else
                        <span aria-disabled="true" style="display:inline-block; font-weight:600; font-size:15px; padding:13px 32px; border-radius:9px; background:rgba(255,255,255,.18); color:rgba(255,255,255,.7); cursor:not-allowed;">Subscribe - link coming soon</span>
                    @endif
                    <p style="font-size:13px; color:rgba(255,255,255,.6); margin:16px 0 0;">Prefer to buy items individually? <a href="{{ \App\Support\Utm::report('https://biome4pets.com/pages/shop', 'shop', 'shop_link') }}" target="_blank" rel="noopener noreferrer" style="color:#816AA1; text-decoration:underline;">Visit our online store</a></p>
                </div>
                @endif

            </div>
        </section>
        @endif

        {{-- Nutritionist diet-review — NO-PLAN FALLBACK. The block normally renders
             inside Phase 1 above, but that whole section only shows when a plan with
             steps exists and the subscribe pitch isn't hidden. So when a QUALIFYING
             report (recommendsDietReview) has no plan / no steps, render the block here
             as its own card so it can never disappear. Mutually exclusive with the
             in-Phase-1 placement (that requires plan_id + steps). Staff-hidden reports
             (hide_subscribe) stay suppressed, matching the existing behaviour. --}}
        @if($report->recommendsDietReview() && ! $report->hide_subscribe && (! $report->plan_id || $report->steps->isEmpty()))
        <section data-reveal class="report-card">
            <div class="report-body">
                @include('report.partials._diet-review')
            </div>
        </section>
        @endif

        {{-- ============================================================ --}}
        {{-- PERSONALISED DIET GUIDANCE (Step 1 of 3 — STATIC scaffold).      --}}
        {{-- Unconditional: renders on every report, after the subscription   --}}
        {{-- options block. The two AI boxes below are EMPTY injection         --}}
        {{-- containers ([data-diet-ai]) that Step 3 fills from the AI call —  --}}
        {{-- the same empty state is the AI-failure state, so it must read     --}}
        {{-- correctly showing nothing. All copy here is static this step.     --}}
        {{-- >>> Mirror any change in resources/views/report/pdf.blade.php. <<< --}}
        {{-- ============================================================ --}}
        @php
            // Shared static copy for the gradual-introduction timeline (web + PDF
            // keep their own copy of this array; identical wording by construction).
            $dietSteps = [
                ['Days 1–2 · Start with a pinch', "Add only a very small amount to your dog's usual food."],
                ['Days 3–4 · Increase slowly', 'Build gradually towards a quarter dose, then half the recommended dose.'],
                ['Days 5–7 · Reach the full dose', 'Increase to the full dose only if your dog remains comfortable and interested in food.'],
            ];
            // Step 3: the AI-generated diet copy (snapshot columns). The WHOLE section
            // is GATED on these — it renders only when there is diet content to show,
            // and is omitted entirely when BOTH are empty (never generated / a failed
            // AI call), rather than showing an empty static scaffold.
            $dietInclude = trim((string) $report->ai_diet_include);
            $dietAvoid = trim((string) $report->ai_diet_avoid);
        @endphp
        @if($dietInclude !== '' || $dietAvoid !== '')
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Your Dog's Personalised Diet Guidance</h2>
            </div>
            <div class="report-body space-y-8">
                <p class="text-gray-700 leading-relaxed">Using microbiome insight to identify what your dog may digest well, what may be less suitable, and how to introduce support safely.</p>

                {{-- TWO-COLUMN AI SECTION — 2 cols on desktop, stacks on mobile/print.
                     The .diet-ai-box divs are EMPTY containers; Step 3 injects the AI
                     copy into them by their data-diet-ai hook. Empty by design here.
                     The panel tint (#F3F8FC / #D9E6F2) has no utility-class equivalent,
                     so the container keeps inline styling — matching the pattern in
                     resources/views/report/partials/_diet-review.blade.php. Typography
                     inside uses the report's utility classes. --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                    <div style="background:#F3F8FC; border:1px solid #D9E6F2; border-left:4px solid #4654A4; border-radius:14px; padding:20px 22px; break-inside:avoid;">
                        <h3 class="font-bold text-navy text-base mb-2"><span style="display:inline-block; width:22px; height:22px; line-height:22px; text-align:center; border-radius:9999px; background:#E3F0FF; color:#4654A4; font-weight:800; vertical-align:middle; margin-right:8px;">+</span>What your dog can digest</h3>
                        <p class="text-gray-700 leading-relaxed mb-4">This section will be interpreted from your dog's microbiome results and health notes.</p>
                        {{-- The "can digest" AI copy. In the PARTIAL case (only the OTHER
                             box has content) this side renders NOTHING — no empty box — so
                             there is never a broken placeholder beside real content. The
                             all-empty case can't reach here (the section is gated above).
                             nl2br(e()) → plain text escaped THEN line-broken: XSS-safe. --}}
                        @if($dietInclude !== '')
                            <div class="diet-ai-box" data-diet-ai="include" style="background:#ffffff; border:1px solid #E3F0FF; border-radius:10px; padding:14px 16px;"><div class="text-gray-700 leading-relaxed">{!! nl2br(e($dietInclude)) !!}</div></div>
                        @endif
                    </div>
                    <div style="background:#F3F8FC; border:1px solid #D9E6F2; border-left:4px solid #4654A4; border-radius:14px; padding:20px 22px; break-inside:avoid;">
                        <h3 class="font-bold text-navy text-base mb-2"><span style="display:inline-block; width:22px; height:22px; line-height:22px; text-align:center; border-radius:9999px; background:#F3E3E3; color:#B4544B; font-weight:800; vertical-align:middle; margin-right:8px;">–</span>What your dog should avoid</h3>
                        <p class="text-gray-700 leading-relaxed mb-4">This section will highlight foods or ingredients that may be less suitable for your dog's current microbiome.</p>
                        {{-- The "avoid" AI copy. Same partial-case rule: empty → NOTHING
                             (no placeholder box). nl2br(e()) → XSS-safe. --}}
                        @if($dietAvoid !== '')
                            <div class="diet-ai-box" data-diet-ai="avoid" style="background:#ffffff; border:1px solid #E3F0FF; border-radius:10px; padding:14px 16px;"><div class="text-gray-700 leading-relaxed">{!! nl2br(e($dietAvoid)) !!}</div></div>
                        @endif
                    </div>
                </div>

                {{-- Diet + supplements --}}
                <div style="break-inside:avoid;">
                    <h3 class="font-bold text-navy text-base mb-2">Diet and supplements work side by side to support gut health</h3>
                    <p class="text-teal font-semibold mb-2">Introduce changes gradually so your dog's microbiome has time to adapt.</p>
                    <p class="text-gray-700 leading-relaxed">A new diet provides the daily foundation, while carefully selected supplements can support the specific areas identified in your dog's microbiome report. For the clearest response, avoid introducing several new products at the same time unless this has been recommended as part of your plan.</p>
                </div>

                {{-- 3-step gradual-introduction timeline — 3 cols desktop, stacks small/print.
                     Card tint has no utility equivalent, so the container stays inline;
                     the number badge is a decorative circle (no utility for its size). --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    @foreach($dietSteps as $i => $dietStep)
                        <div style="background:#fff; border:1px solid #e3e9ef; border-radius:12px; padding:16px 18px; break-inside:avoid;">
                            <div style="width:26px; height:26px; line-height:26px; text-align:center; border-radius:9999px; background:#4654A4; color:#fff; font-weight:700; margin-bottom:10px;">{{ $i + 1 }}</div>
                            <h4 class="font-bold text-navy text-base mb-1">{{ $dietStep[0] }}</h4>
                            <p class="text-gray-700 leading-relaxed">{{ $dietStep[1] }}</p>
                        </div>
                    @endforeach
                </div>

                {{-- Sensitive-dog callout — the light-blue border + teal left accent has no
                     single utility equivalent, so the tint container stays inline. --}}
                <div style="background:#FAF8FF; border:1px solid #E3F0FF; border-left:4px solid #4654A4; border-radius:12px; padding:16px 18px; break-inside:avoid;">
                    <h4 class="font-bold text-navy text-base mb-1">For dogs that are sensitive to change</h4>
                    <p class="text-gray-700 leading-relaxed">Introduce the supplement more gradually over two weeks. Monitor appetite, interest in food, behaviour and stool quality throughout the transition.</p>
                </div>

                {{-- ============================================================ --}}
                {{-- BONE BROTH (Boil & Broth) — web. Visibility gate + all content --}}
                {{-- come from App\Support\BoneBroth::forReport() (single source for   --}}
                {{-- web + PDF): shows ONLY when dysbiosis is Low, no bone broth is    --}}
                {{-- already in the plan, and the picked flavour's catalog product    --}}
                {{-- exists with a url. Chicken/beef are SEPARATE catalog products     --}}
                {{-- (found by the bone_broth_flavour marker), each its own link,      --}}
                {{-- price and image.                                                  --}}
                {{-- >>> Mirror any change in resources/views/report/pdf.blade.php. <<< --}}
                {{-- ============================================================ --}}
                @php $bb = \App\Support\BoneBroth::forReport($report); @endphp
                @if($bb)
                <div class="bone-broth-block" data-bb-selected="{{ $bb['selected'] }}" style="background:#F3F8FC; border:1px solid #D9E6F2; border-left:4px solid #4654A4; border-radius:14px; padding:20px 22px; break-inside:avoid;">
                    <style>
                        .bone-broth-block .bb-tab{cursor:pointer; border:1.5px solid #4654A4; background:#fff; color:#38427F; font-weight:600; font-size:14px; padding:8px 18px; border-radius:8px;}
                        .bone-broth-block .bb-tab[aria-selected="true"]{background:#4654A4; color:#fff;}
                    </style>
                    <h3 class="font-bold text-navy text-base mb-2">Bone broth from Boil &amp; Broth</h3>
                    <p class="text-gray-700 leading-relaxed mb-4">{{ $bb['wording'] }}</p>
                    <p class="text-navy font-semibold mb-4">{{ $bb['recommendation'] }}</p>

                    {{-- Flavour switcher — preselects the recommended flavour; for "either"
                         neither is preselected (data-bb-selected is empty). A tab shows only
                         when that flavour's catalog product exists with a url. --}}
                    <div class="bb-switcher" role="tablist" aria-label="Choose a bone broth flavour" style="display:flex; gap:10px; margin-bottom:14px; flex-wrap:wrap;">
                        @if($bb['chicken'])
                            <button type="button" class="bb-tab" data-flavour="chicken" role="tab" aria-selected="{{ $bb['selected'] === 'chicken' ? 'true' : 'false' }}">Chicken</button>
                        @endif
                        @if($bb['beef'])
                            <button type="button" class="bb-tab" data-flavour="beef" role="tab" aria-selected="{{ $bb['selected'] === 'beef' ? 'true' : 'false' }}">Beef</button>
                        @endif
                    </div>

                    @if($bb['selected'] === null)
                        <p class="text-sm text-gray-700 mb-3">Both flavours suit your dog — choose whichever you prefer.</p>
                    @endif

                    {{-- Per-flavour panels (price + image + buy button) from the catalog
                         product. The switcher shows only the selected flavour's panel (both
                         shown for "either" / no-JS). The button links to that product's own
                         Shopify url, new tab, matching the existing "Shop Now" teal CTA. --}}
                    {{-- Each flavour renders as the same horizontal product card used by the
                         plan steps above (image left at 140px, details right): same flex row,
                         radius, border, shadow and thumb fallback. The .bb-panel wrapper and
                         data-flavour hook are unchanged so the switcher JS still toggles which
                         card shows. Only the fields bone broth actually has are shown (name,
                         price, short description, Shop Now) — no Dose/Duration/Quantity. --}}
                    @foreach(['chicken', 'beef'] as $f)
                        @if($bb[$f])
                            <div class="bb-panel" data-flavour="{{ $f }}" style="margin-bottom:12px;">
                                <div class="lift plan-product" style="display:flex; flex-wrap:wrap; gap:20px; padding:20px; border:1px solid #e3e9ef; border-radius:14px; background:#fff; box-shadow:0 1px 2px rgba(48,28,71,.06),0 8px 24px rgba(48,28,71,.06);">
                                    @if($bb[$f]['image'])
                                        <div class="plan-product__thumb" style="flex:0 0 140px; width:140px; height:140px; border-radius:10px; border:1px solid #e3e9ef; overflow:hidden; background:#f0f4f8;">
                                            <img src="{{ $bb[$f]['image'] }}" alt="Boil &amp; Broth {{ ucfirst($f) }} bone broth" style="width:100%; height:100%; object-fit:cover; display:block;">
                                        </div>
                                    @else
                                        <div class="plan-product__thumb" style="flex:0 0 140px; width:140px; height:140px; border-radius:10px; background:#E3F0FF; display:flex; align-items:center; justify-content:center;">
                                            <div class="bg-navy" style="width:56px; height:56px; border-radius:9999px; display:flex; align-items:center; justify-content:center;">
                                                <span class="text-white" style="font-size:24px; font-weight:700;">{{ strtoupper(substr($bb[$f]['name'] ?: '?', 0, 1)) }}</span>
                                            </div>
                                        </div>
                                    @endif
                                    <div style="flex:1; min-width:0;">
                                        <h4 class="text-navy" style="font-weight:600; font-size:18px; margin:0;">{{ $bb[$f]['name'] }}</h4>
                                        @if($bb[$f]['price'])
                                            <div style="font-size:14px; color:#55505A; margin:2px 0 12px; font-weight:500;"><b style="color:#55505A;">&pound;{{ $bb[$f]['price'] }}</b></div>
                                        @endif
                                        @if($bb[$f]['description'])
                                            <p class="text-sm" style="margin:5px 0 0;">{{ $bb[$f]['description'] }}</p>
                                        @endif
                                        <div style="margin-top:16px;">
                                            <a class="bb-buy bg-teal hover:bg-teal/90 text-white" href="{{ $bb[$f]['url'] }}" target="_blank" rel="noopener noreferrer" style="display:inline-block; text-align:center; font-weight:600; font-size:14px; text-decoration:none; padding:11px 24px; border-radius:8px;">Shop Now</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                    <script>
                        (function () {
                            var block = document.currentScript.closest('.bone-broth-block');
                            if (!block) return;
                            var tabs = block.querySelectorAll('.bb-tab');
                            var panels = block.querySelectorAll('.bb-panel');
                            function select(flavour) {
                                block.setAttribute('data-bb-selected', flavour || '');
                                tabs.forEach(function (t) { t.setAttribute('aria-selected', t.dataset.flavour === flavour ? 'true' : 'false'); });
                                var none = (flavour === null || flavour === '');
                                panels.forEach(function (p) { p.style.display = none ? 'block' : (p.dataset.flavour === flavour ? 'block' : 'none'); });
                            }
                            tabs.forEach(function (t) { t.addEventListener('click', function () { select(t.dataset.flavour); }); });
                            select(block.getAttribute('data-bb-selected'));
                        })();
                    </script>
                </div>
                @endif

                {{-- What to watch for --}}
                <div style="break-inside:avoid;">
                    <h3 class="font-bold text-navy text-base mb-2">What to watch for</h3>
                    <p class="text-gray-700 leading-relaxed">Loose stools can occur when introducing a new diet or supplement while the microbiome adjusts. This should be monitored alongside your dog's appetite, behaviour and interest in food. If symptoms are persistent, marked, or you are concerned at any point, please pause the new addition and contact us for guidance.</p>
                </div>

                {{-- Important disclaimer — maps cleanly to the amber utilities used
                     elsewhere in the app, so no inline styling is needed. --}}
                <div class="bg-amber-50 border border-amber-300 rounded-2xl p-4" style="break-inside:avoid;">
                    <h4 class="font-bold text-amber-700 text-base mb-1">Important</h4>
                    <p class="text-amber-700 leading-relaxed">Please use this information alongside guidance from your nutritionist or veterinary professional. These suggestions are intended to be built into a complete diet plan and should not be taken in isolation.</p>
                </div>
            </div>
        </section>
        @endif

        {{-- ============================================================ --}}
        {{-- 8b. MICROBIOME RESTORATION (legacy flat list) --}}
        {{-- Fallback: shown only when the plan layout above is NOT rendered --}}
        {{-- (no plan applied, or no steps), so older reports still render. --}}
        {{-- Remove in a later cleanup slice. Also hidden by hide_subscribe — it's --}}
        {{-- the same commercial "products to buy" pitch. --}}
        {{-- ============================================================ --}}
        @if(! $report->hide_subscribe && (! $report->plan_id || $report->steps->isEmpty()) && $report->catalogProducts->count() > 0)
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Microbiome Restoration</h2>
            </div>
            <div class="report-body space-y-6">
                <div>
                    <h3 class="text-lg font-bold text-navy mb-2">Product Protocol</h3>
                    <p class="text-gray-700 leading-relaxed">Based on your dog's microbiome analysis, a structured and phased approach is recommended.</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    @foreach($report->catalogProducts as $product)
                        <div class="border border-gray-200 rounded-2xl overflow-hidden flex flex-col lift">
                            @if($product->image_path)
                                <img
                                    src="{{ $product->image_path }}"
                                    alt="{{ $product->name }}"
                                    class="w-full h-48 object-cover"
                                >
                            @else
                                <div class="w-full h-48 bg-light-blue flex items-center justify-center">
                                    <div class="w-20 h-20 rounded-full bg-navy flex items-center justify-center">
                                        <span class="text-3xl font-bold text-white">{{ strtoupper(substr($product->name ?: '?', 0, 1)) }}</span>
                                    </div>
                                </div>
                            @endif
                            <div class="p-4 flex flex-col flex-1">
                                <h4 class="font-semibold text-navy mb-1">{{ $product->name }}</h4>
                                @if($product->description)
                                    <p class="text-sm text-gray-600 mb-4 flex-1">{{ $product->description }}</p>
                                @else
                                    <div class="flex-1"></div>
                                @endif
                                @if($product->url)
                                    <a
                                        href="{{ $product->url }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-block w-full text-center bg-teal hover:bg-teal/90 text-white text-sm font-semibold py-2.5 px-4 rounded-lg shadow-sm hover:shadow-md hover:-translate-y-0.5 transition duration-300"
                                    >
                                        Shop Now
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
        @endif

        {{-- ============================================================ --}}
        {{-- HELP AND CONTACTS (Static) --}}
        {{-- ============================================================ --}}
        <section data-reveal class="report-card">
            <div class="report-head">
                <h2 class="text-lg font-bold tracking-tight">Help and Contacts</h2>
            </div>
            <div class="report-body space-y-6">
                {{-- Static report-text blocks: admin-editable in Settings → Report Text,
                     resolved via ReportContent so the PDF shows identical copy. --}}
                <div>
                    <h3 class="font-bold text-navy text-base mb-2">About This Report</h3>
                    <p class="text-gray-700 leading-relaxed">{!! nl2br(e(\App\Support\ReportContent::reportAboutText())) !!}</p>
                </div>

                <div>
                    <h3 class="font-bold text-navy text-base mb-2">Our Approach</h3>
                    <ul class="text-sm text-gray-700 space-y-1 list-disc list-inside">
                        @foreach(\App\Support\ReportContent::reportApproachLines() as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                </div>

                <div>
                    <h3 class="font-bold text-navy text-base mb-2">Support &amp; Next Steps</h3>
                    <p class="text-gray-700 leading-relaxed">{!! nl2br(e(\App\Support\ReportContent::reportSupportText())) !!}</p>
                </div>

                {{-- Static veterinary disclaimer: applies to ALL reports (first test and retest). --}}
                <div style="border-top:1px solid #e5e7eb; padding-top:16px;">
                    <h3 class="font-bold text-navy text-base mb-2">Important Veterinary Disclaimer</h3>
                    <p class="text-gray-700 leading-relaxed">Your dog's gut microbiome provides valuable insights into their digestive health and overall wellbeing, but it represents only one part of their wider health picture. Microbiome analysis is not a substitute for veterinary examination, diagnosis or treatment. If you have any concerns about your dog's health, or they are showing signs of discomfort, distress, illness or pain, please seek advice from your veterinary surgeon promptly. At Biome4Pets, our aim is to support your dog's wellbeing through better understanding of their gut microbiome, working alongside, not replacing, professional veterinary care.</p>
                </div>
            </div>
        </section>

    </main>

    {{-- ============================================================ --}}
    {{-- 9. FOOTER --}}
    {{-- ============================================================ --}}
    <footer class="bg-navy text-white mt-8 w-full">
        <div class="max-w-5xl mx-auto px-8 py-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <img src="/images/biome4pets-logo-white.png" alt="Biome4Pets" style="height:48px; width:auto; display:block;">
            </div>
            <div class="text-sm text-blue-200 space-y-1 sm:text-right">
                <p><a href="mailto:info@biome4pets.com" style="color:inherit; text-decoration:underline;">info@biome4pets.com</a></p>
                <p><a href="https://www.biome4pets.com" target="_blank" rel="noopener noreferrer" style="color:inherit; text-decoration:underline;">www.biome4pets.com</a></p>
            </div>
        </div>
    </footer>

    {{-- ============================================================ --}}
    {{-- SCROLL REVEAL (minimal, graceful) --}}
    {{-- ============================================================ --}}
    <script>
        (function () {
            var els = document.querySelectorAll('[data-reveal]');
            if (!els.length) return;

            var reveal = function (el) { el.classList.add('is-visible'); };

            var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            // No IntersectionObserver support or reduced motion: show everything immediately.
            if (reduceMotion || !('IntersectionObserver' in window)) {
                els.forEach(reveal);
                return;
            }

            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        reveal(entry.target);
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.08, rootMargin: '0px 0px -40px 0px' });

            els.forEach(function (el) { observer.observe(el); });
        })();
    </script>

    {{-- ============================================================ --}}
    {{-- CHART.JS SCRIPTS --}}
    {{-- ============================================================ --}}
    <script>
        // Shared with the PDF's SVG pies — see app/Support/ReportContent.php.
        const pieColors = @json(\App\Support\ReportContent::PHYLUM_COLORS);
        const pieColorFallback = @json(\App\Support\ReportContent::PHYLUM_COLOR_FALLBACK);

        function getPieColor(label) {
            return pieColors[label] || pieColorFallback;
        }

        @if(count($phylumData) > 0)
        // Healthy Dog pie chart
        (function() {
            // Shared baseline — see app/Support/ReportContent.php.
            const healthyData = @json(\App\Support\ReportContent::HEALTHY_DOG_PHYLA);
            const labels = Object.keys(healthyData);
            const values = Object.values(healthyData);
            new Chart(document.getElementById('healthyPieChart'), {
                type: 'pie',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: labels.map(l => getPieColor(l)),
                        borderWidth: 2,
                        borderColor: '#ffffff',
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: { position: 'bottom', labels: { boxWidth: 12, padding: 10, font: { size: 11 } } },
                        tooltip: { callbacks: { label: ctx => ctx.label + ': ' + ctx.raw + '%' } }
                    }
                }
            });
        })();

        // Your Dog pie chart - top 6 phyla, rest grouped as "Other"
        (function() {
            const rawData = @json($phylumData);
            const sorted = Object.entries(rawData).sort((a, b) => b[1] - a[1]);
            const top6 = sorted.slice(0, 6);
            const rest = sorted.slice(6);
            const otherTotal = rest.reduce((sum, entry) => sum + entry[1], 0);
            const labels = top6.map(e => e[0]);
            const values = top6.map(e => e[1]);
            if (otherTotal > 0) {
                labels.push('Other');
                values.push(Math.round(otherTotal * 100) / 100);
            }
            new Chart(document.getElementById('yourDogPieChart'), {
                type: 'pie',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: labels.map(l => getPieColor(l)),
                        borderWidth: 2,
                        borderColor: '#ffffff',
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: { position: 'bottom', labels: { boxWidth: 12, padding: 10, font: { size: 11 } } },
                        tooltip: { callbacks: { label: ctx => ctx.label + ': ' + ctx.raw + '%' } }
                    }
                }
            });
        })();

        // Phylum Distribution Donut
        (function() {
            const rawData = @json($phylumData);
            const sorted = Object.entries(rawData).sort((a, b) => b[1] - a[1]);
            const top6 = sorted.slice(0, 6);
            const rest = sorted.slice(6);
            const otherTotal = rest.reduce((sum, entry) => sum + entry[1], 0);
            const labels = top6.map(e => e[0]);
            const values = top6.map(e => e[1]);
            if (otherTotal > 0) {
                labels.push('Other');
                values.push(Math.round(otherTotal * 100) / 100);
            }
            const colors = labels.map(l => getPieColor(l));

            new Chart(document.getElementById('phylumDonutChart'), {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: colors,
                        borderWidth: 2,
                        borderColor: '#ffffff',
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    cutout: '65%',
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: ctx => ctx.label + ': ' + ctx.raw + '%' } }
                    }
                }
            });

            // Build custom legend
            const legendEl = document.getElementById('phylumDonutLegend');
            if (legendEl) {
                labels.forEach((label, i) => {
                    const row = document.createElement('div');
                    row.className = 'flex items-center gap-2';
                    row.innerHTML = '<span style="width:12px;height:12px;border-radius:50%;background:' + colors[i] + ';display:inline-block;flex-shrink:0;"></span>'
                        + '<span class="text-gray-700">' + label + '</span>'
                        + '<span class="font-semibold text-navy ml-auto">' + values[i] + '%</span>';
                    legendEl.appendChild(row);
                });
            }
        })();
        @endif

        // Key Microbes bar charts
        @php
            $microbeConfigsData = collect($microbes)->values()->map(function($m, $i) {
                return [
                    'index' => $i,
                    'name' => $m['name'],
                    'target' => $m['target'],
                    'high' => $m['high'],
                    'low' => $m['low'],
                    'value' => $m['value'],
                ];
            })->toArray();
        @endphp
        const microbeConfigs = @json($microbeConfigsData);

        microbeConfigs.forEach(function(cfg) {
            const canvas = document.getElementById('microbeChart' + cfg.index);
            if (!canvas) return;

            const allValues = [cfg.target, cfg.high, cfg.low, cfg.value];
            const suggestedMax = Math.ceil(Math.max(...allValues) * 1.2);

            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: ['Target', 'High', 'Low', 'Your Pet'],
                    datasets: [{
                        data: allValues,
                        // Brand palette, shade = level (darker = higher, lighter = lower),
                        // matching the PDF bars: Target / High / Low / Your Pet.
                        backgroundColor: ['#2D8BBA', '#31356E', '#6CE5E8', '#4168D5'],
                        borderRadius: 4,
                        // Auto-fit to the available width, capped at 40px — so the
                        // four bars shrink rather than crowd on narrow phones.
                        maxBarThickness: 40,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: ctx => ctx.raw + '%' } }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            suggestedMax: suggestedMax,
                            ticks: { callback: val => val + '%' },
                            grid: { color: 'rgba(0,0,0,0.05)' }
                        },
                        x: {
                            grid: { display: false },
                            // Keep the four short labels horizontal + readable, and
                            // never drop one, even on a narrow phone canvas.
                            ticks: { font: { size: 11 }, maxRotation: 0, minRotation: 0, autoSkip: false }
                        }
                    }
                }
            });
        });

        // (The Gut Wall gauge was removed in Stage 3 — the six insights now render
        // as consistent colour-coded cards; see the Health Insights section.)
    </script>

</body>
</html>
