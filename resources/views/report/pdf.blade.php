{{--
    ============================================================================
    THIS REPORT RENDERS IN TWO PLACES:
      - Web view : resources/views/report/show.blade.php   (Tailwind + Chart.js)
      - PDF      : resources/views/report/pdf.blade.php     (this file, DomPDF)

    They are SEPARATE templates on purpose. DomPDF CANNOT use the web's Tailwind
    CSS, and CANNOT run JavaScript (so the web's Chart.js charts do not exist
    here). This template therefore uses DomPDF-safe markup only:
      - layout via <table> / inline-block, NEVER flexbox or grid
      - charts as server-side SVG delivered through <img src="data:image/svg+xml">
        (DomPDF renders SVG ONLY via an <img>; an inline <svg> shows BLANK)
      - simple CSS, no remote images during render

    SHARED CONTENT/DATA lives in app/Support/ReportContent.php (microbes,
    insights, phylum colours, healthy-dog baseline) so it stays in sync with the
    web view. Styling is duplicated by necessity and is NOT shared.

    >>> IF YOU CHANGE REPORT CONTENT OR LAYOUT, UPDATE BOTH TEMPLATES. <<<
    See docs/report-pdf.md.
    ============================================================================
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        /* Top margin on every page; bottom margin reserves space for the fixed
           footer so flowing content never renders under it.
           NOTE: a universal `* { margin: 0 }` reset NULLIFIES @page margins in
           DomPDF (the reset wins over the page box). Reset margins on a concrete
           element list instead, and keep box-sizing on the universal selector. */
        @page {
            margin: 20mm 11mm 20mm 11mm;
        }
        * {
            box-sizing: border-box;
        }
        body, div, table, tr, td, th, p, h1, h2, h3, h4, h5, h6, ul, ol, li, span, img {
            margin: 0;
            padding: 0;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #55505A;
            line-height: 1.6;
        }
        table {
            border-collapse: collapse;
        }
        p {
            margin-bottom: 8px;
            font-family: Arial, sans-serif;
            font-size: 11px;
            color: #55505A;
        }
        h3 {
            font-size: 14px;
            color: #301C47;
            margin-bottom: 6px;
            font-family: Arial, sans-serif;
        }
        li {
            font-family: Arial, sans-serif;
            font-size: 11px;
            margin-bottom: 3px;
            color: #55505A;
        }
        /* Arrow glyphs (↑ ↓ →): the body font maps to DomPDF's Helvetica, which has
           NO arrow glyphs and renders them as "?". DejaVu Sans is bundled with DomPDF
           and DOES contain them, so every retest arrow is wrapped in this class to
           render that one glyph in DejaVu Sans while the rest stays in the brand font. */
        .rt-arrow { font-family: 'DejaVu Sans', sans-serif; }
        /* Reusable section chrome */
        .section { max-width: 750px; margin: 0 auto 20px auto; page-break-inside: avoid; }
        .section-bar { background-color: #301C47; color: #ffffff; padding: 14px 20px; font-size: 20px; font-weight: bold; }
        .section-body { background-color: #ffffff; border: 1px solid #e6e6ea; border-top: none; padding: 20px; }
        .accent-bar { border-left: 4px solid #4654A4; padding-left: 14px; margin-top: 6px; }
    </style>
</head>
<body>

@php
    use App\Models\Setting;
    use App\Support\ReportContent;
    use App\Support\ChartSvg;

    $phylumData = $report->phylum_data ?? [];
    $petName = $report->petField('name') ?: 'your dog';
    $ownerName = !empty($report->petClient?->name) ? $report->petClient->name : 'Owner';
    $reportDate = \Carbon\Carbon::parse($report->report_date)->format('F j, Y');

    // Shared data — see app/Support/ReportContent.php (kept in sync with the web view).
    $healthyDog = ReportContent::HEALTHY_DOG_PHYLA;
    $top6 = ReportContent::topPhyla($phylumData);
    $microbes = ReportContent::keyMicrobes($report);
    // Stage 3: the six insights as colour-coded cards (band + comment + direction),
    // override-aware and identical to the web view. Replaces the old gut-wall gauge.
    $insights = ReportContent::healthInsights($report);

    // Diversity / Species Richness / Dysbiosis: label + colour by threshold.
    // Band cutoffs + labels come from ONE place (ReportContent — identical to the
    // web view by construction); this view only maps the tone to its hex palette.
    $toneHex = ['bad' => '#dc2626', 'warn' => '#d97706', 'good' => '#16a34a'];

    $ds = $report->diversity_score ?? 0;
    $dsBand = ReportContent::diversityBand($ds);
    $dsLabel = $dsBand['label']; $dsColor = $toneHex[$dsBand['tone']];
    $dsPercent = min(max(($ds / 4) * 100, 0), 100);

    $sr = $report->species_richness ?? 0;
    $srBand = ReportContent::richnessBand($sr);
    $srLabel = $srBand['label']; $srColor = $toneHex[$srBand['tone']];

    $dyb = $report->dysbiosis_score ?? 0;
    $dybBand = ReportContent::dysbiosisBand($dyb);
    $dybLabel = $dybBand['label']; $dybColor = $toneHex[$dybBand['tone']];

    $classification = $report->microbiome_classification ?? 'Unknown';

    // Boilerplate "signs of stability" (mirrors the web view), pet-name templated.
    $signsOfStability = trim((string) Setting::get(Setting::SIGNS_OF_STABILITY, ''));
    $signsOfStability = $signsOfStability !== ''
        ? str_replace(['{pet}', '{Pet}'], $petName, $signsOfStability)
        : '';

    $logoPath = public_path('images/biome4pets-logo.png');
    // DomPDF-safe charts live in App\Support\ChartSvg (server-side SVG emitted as
    // <img> data-URIs — DomPDF renders SVG ONLY via <img>, never inline).
@endphp

{{-- Fixed footer bar on every page. DomPDF positions fixed elements relative to
     the content box (inside the @page margins), so to sit FLUSH at the physical
     page bottom and span FULL width we push out past the margins with negative
     offsets: bottom:-20mm = the 20mm bottom margin (→ page edge), left/right:-11mm
     = the 11mm side margins (→ edge to edge). The 14mm bar fits inside the 20mm
     bottom margin (~6mm clearance), so body content never collides. Left group
     (logo + Biome4Pets Ltd) and right group (email + URL) via a 2-cell table,
     vertically centred. --}}
<div style="background-color: #301C47; color: #ffffff; position: fixed; bottom: -20mm; left: -11mm; right: -11mm; height: 14mm;">
    <table width="100%" cellpadding="0" cellspacing="0" style="height: 14mm; border-collapse: collapse;">
        <tr>
            <td style="vertical-align: middle; height: 14mm; padding-left: 24px; white-space: nowrap; font-family: Arial, sans-serif;">
                <img src="{{ public_path('images/biome4pets-logo-white.png') }}" style="height: 30px; vertical-align: middle; margin-right: 10px;" />
                <span style="vertical-align: middle; font-size: 11px; font-weight: bold; color: #ffffff;">Biome4Pets Ltd</span>
            </td>
            <td style="vertical-align: middle; height: 14mm; padding-right: 24px; text-align: right; white-space: nowrap; font-family: Arial, sans-serif; font-size: 11px; color: #ffffff;">
                <a href="mailto:info@biome4pets.com" style="color:#ffffff; text-decoration:underline;">info@biome4pets.com</a> &nbsp;&nbsp;&bull;&nbsp;&nbsp; <a href="https://www.biome4pets.com" style="color:#ffffff; text-decoration:underline;">www.biome4pets.com</a>
            </td>
        </tr>
    </table>
</div>

{{-- Fixed running header: DARK logo (inner pages are white), top-left, on every
     page. DomPDF positions fixed `top` relative to the content box (inside the
     @page margin), so top:-14mm lifts it into the top margin (~6mm from the page
     edge) — above body content, which starts at the 20mm margin. --}}
<div style="position: fixed; top: -14mm; left: 0;">
    <img src="{{ $logoPath }}" style="height: 34px;" />
</div>
{{-- Cover (page 1) exclusion: position:absolute paints on the FIRST page only, so
     this white band masks the running header on the cover — where the centred logo
     already lives — without affecting pages 2+. top:-20mm aligns it with the page
     edge to cover the header band; higher z-index paints it over the fixed logo. --}}
<div style="position: absolute; top: -20mm; left: 0; right: 0; height: 20mm; background-color: #ffffff; z-index: 5;"></div>

{{-- ================================================================ --}}
{{-- SECTION 1: COVER PAGE --}}
{{-- A dedicated title page: a full-height single-cell table vertically centres
{{-- the cover block so it fills the page instead of crowding the top. The TOC
{{-- below carries page-break-before, so the cover owns page 1 by itself. --}}
{{-- ================================================================ --}}
<table style="width: 100%; height: 245mm;" cellspacing="0" cellpadding="0">
    <tr>
        <td style="vertical-align: middle; text-align: center;">
            <div style="padding-bottom: 34px; font-family: Arial, sans-serif;">
                <span style="font-size: 28px; font-weight: bold; color: #301C47;">Biome4Pets</span><br>
                <span style="font-size: 13px; color: #4654A4;">Microbiome Testing Service</span>
            </div>

            <div style="background-color: #E3F0FF; padding: 52px 30px; text-align: center;">
                <div style="margin-bottom: 22px;"><img src="{{ $logoPath }}" style="width: 185px;" /></div>
                <div style="font-size: 33px; font-weight: bold; color: #301C47; margin-bottom: 22px;">Petbiome Microbiome Profile</div>
                <div style="height: 3px; width: 70px; background-color: #4654A4; margin: 0 auto 22px auto;"></div>
                <div style="font-size: 13px; color: #4654A4; text-transform: uppercase; letter-spacing: 3px; margin-bottom: 10px;">Prepared For</div>
                <div style="font-size: 24px; font-weight: bold; color: #301C47; margin-bottom: 8px;">{{ $ownerName }} &amp; {{ $report->petField('name') }}</div>
                <div style="font-size: 13px; color: #55505A;">{{ $reportDate }}</div>
            </div>

            <div style="padding-top: 34px;">
                <span style="font-size: 12px; color: #55505A;"><a href="mailto:info@biome4pets.com" style="color:#55505A; text-decoration:underline;">info@biome4pets.com</a> &nbsp;&nbsp;&bull;&nbsp;&nbsp; <a href="https://www.biome4pets.com" style="color:#55505A; text-decoration:underline;">www.biome4pets.com</a></span>
            </div>
        </td>
    </tr>
</table>

{{-- ================================================================ --}}
{{-- SECTION 2: TABLE OF CONTENTS --}}
{{-- ================================================================ --}}
<div style="page-break-before: always;"></div>
<div class="section">
    <div class="section-bar">Table of Contents</div>
    <div class="section-body">
        @php
            $toc = [
                'Veterinary Summary', 'Your Dog\'s Personal Summary', 'Microbiome Overview',
                // Retest headline — listed only for a linked retest (renders before the
                // phyla breakdown); a normal report's contents are unchanged.
                ...($report->isRetest() && !empty($report->retest_comparison) ? ['Retest Progress'] : []),
                'Your Dog vs Healthy Microbiome', 'Microbiome Classification',
                'Key Microbes', 'Microbiome-Driven Health Insights',
                // The plan/subscribe section is omitted from the contents when staff
                // have hidden it, so the TOC never lists a section that isn't rendered.
                ...(! $report->hide_subscribe ? ['Recommended Next Steps'] : []),
                'Help and Contacts',
            ];
        @endphp
        @foreach($toc as $i => $item)
            <div style="padding: 8px 0; {{ $loop->last ? '' : 'border-bottom: 1px dotted #cccccc;' }} font-size: 13px;">
                <span style="color: #4654A4; font-weight: bold;">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                &nbsp;&mdash;&nbsp; {{ $item }}
            </div>
        @endforeach
    </div>
</div>

{{-- ================================================================ --}}
{{-- SECTION 3: VETERINARY SUMMARY --}}
{{-- ================================================================ --}}
<div style="page-break-before: always;"></div>
<div class="section">
    <div class="section-bar">Veterinary Summary</div>
    <div class="section-body">
        <p>This is the most important section of your report. Imbalances in the gut microbiome (dysbiosis) can contribute to inflammation, digestive issues, and reduced gut stability. These are often driven by specific bacterial groups that disrupt normal gut function. We have identified key imbalances in your dog's microbiome. Addressing these is the most effective way to restore balance and improve overall health.</p>

        <table style="width: 100%; margin-top: 14px;" cellspacing="0" cellpadding="0">
            <tr>
                <td style="width: 48%; vertical-align: top;">
                    <div style="background-color: #E3F0FF; padding: 15px;">
                        <div style="font-size: 13px; font-weight: bold; color: #301C47; margin-bottom: 4px;">Priority Guidance</div>
                        <div style="font-size: 11px; color: #301C47;">Focus on the recommendations in this section before making other dietary changes. Correcting the primary imbalance may reduce the need for further intervention.</div>
                    </div>
                </td>
                <td style="width: 4%;"></td>
                <td style="width: 48%; vertical-align: top;">
                    <div style="background-color: #E3F0FF; padding: 15px;">
                        <div style="font-size: 13px; font-weight: bold; color: #301C47; margin-bottom: 4px;">Summary of Findings</div>
                        <div style="font-size: 11px; color: #301C47;">Below is a summary of the dysbiosis identified, along with targeted recommendations to help restore balance.</div>
                        <div style="font-size: 11px; color: #301C47; margin-top: 8px;">Support: For questions or further guidance, contact <a href="mailto:info@biome4pets.com" style="color:#301C47; text-decoration:underline;">info@biome4pets.com</a></div>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</div>

{{-- ================================================================ --}}
{{-- SECTION 4: YOUR DOG'S PERSONAL SUMMARY --}}
{{-- ================================================================ --}}
@if(filled($report->ai_summary) || !empty($report->vet_summary) || filled($report->goal) || !empty($report->recommended_actions) || filled($report->vet_notes) || $signsOfStability !== '')
<div class="section">
    <div class="section-bar">Your Dog's Personal Summary</div>
    <div class="section-body">
        @if(filled($report->ai_summary))
            <p>{{ $report->ai_summary }}</p>
        @endif

        @if(!empty($report->vet_summary))
            <p>{{ $report->vet_summary }}</p>
        @endif

        @if(filled($report->goal))
            <h3 style="margin-top: 14px;">Goal</h3>
            <div class="accent-bar">
                <p>{!! nl2br(e($report->goal)) !!}</p>
            </div>
        @endif

        @if(!empty($report->recommended_actions))
            <h3 style="margin-top: 14px;">Recommended Actions</h3>
            <div class="accent-bar">
                <p>{!! nl2br(e($report->recommended_actions)) !!}</p>
            </div>
        @endif

        @if(filled($report->vet_notes))
            <h3 style="margin-top: 14px;">Additional Notes</h3>
            <p>{!! nl2br(e($report->vet_notes)) !!}</p>
        @endif

        @if($signsOfStability !== '')
            <h3 style="margin-top: 14px;">Signs of Stability</h3>
            <p>{!! nl2br(e($signsOfStability)) !!}</p>
        @endif
    </div>
</div>
@endif

{{-- ================================================================ --}}
{{-- SECTION 5: UNDERSTANDING YOUR DOG'S RESULTS --}}
{{-- ================================================================ --}}
<div class="section">
    <div class="section-bar">Understanding Your Dog's Results</div>
    <div class="section-body">
        <p>This section explains the current state of your dog's microbiome, including how stable, diverse, and resilient it is &mdash; key factors that influence gut health and overall wellbeing.</p>

        {{-- What each of the three Microbiome Overview scores means. Copy is shared
             with the web view — see app/Support/ReportContent.php. --}}
        @foreach(ReportContent::resultsExplanations() as $explanation)
            {{-- font-size 11px matches the intro <p> and the PDF body base, so the whole
                 section is one consistent size (the body text was 10px — 1px smaller —
                 which looked inconsistent). Bold title + normal body is the hierarchy. --}}
            <div style="margin-top: 10px;">
                <div style="font-size: 11px; font-weight: bold; color: #301C47;">{{ $explanation['title'] }}</div>
                <div style="font-size: 11px; color: #55505A; margin-top: 2px; line-height: 1.6;">{{ $explanation['text'] }}</div>
            </div>
        @endforeach
    </div>
</div>

{{-- ================================================================ --}}
{{-- SECTION 6: MICROBIOME OVERVIEW --}}
{{-- ================================================================ --}}
<div class="section">
    <div class="section-bar">Microbiome Overview</div>
    <div class="section-body">
        <table style="width: 100%; table-layout: fixed;" cellspacing="0" cellpadding="0">
            <tr>
                {{-- Diversity Score --}}
                <td style="width: 32%; vertical-align: top;">
                    <div style="background-color: #FAF8FF; border: 2px solid #4654A4; padding: 14px; text-align: center;">
                        <div style="font-size: 11px; color: #55505A; font-weight: bold; margin-bottom: 6px;">Diversity Score</div>
                        <div style="font-size: 34px; font-weight: bold; color: {{ $dsColor }};">{{ $ds }}</div>
                        <div style="font-size: 11px; font-weight: bold; color: {{ $dsColor }}; margin-top: 2px;">{{ $dsLabel }}</div>
                        <div style="font-size: 9px; color: #55505A; margin-top: 8px; line-height: 1.7;">
                            @foreach(ReportContent::diversityLegend() as $b)<span style="color:{{ $toneHex[$b['tone']] }}; font-weight:bold;">{{ $b['label'] }}</span> {{ $b['range'] }}@if(!$loop->last)<br>@endif @endforeach
                        </div>
                    </div>
                </td>
                <td style="width: 2%;"></td>
                {{-- Species Richness --}}
                <td style="width: 32%; vertical-align: top;">
                    <div style="background-color: #FAF8FF; border: 2px solid #4654A4; padding: 14px; text-align: center;">
                        <div style="font-size: 11px; color: #55505A; font-weight: bold; margin-bottom: 6px;">Species Richness</div>
                        <div style="font-size: 34px; font-weight: bold; color: {{ $srColor }};">{{ $sr }}</div>
                        <div style="font-size: 11px; font-weight: bold; color: {{ $srColor }}; margin-top: 2px;">{{ $srLabel }}</div>
                        <div style="font-size: 9px; color: #55505A; margin-top: 8px; line-height: 1.7;">
                            @foreach(ReportContent::richnessLegend() as $b)<span style="color:{{ $toneHex[$b['tone']] }}; font-weight:bold;">{{ $b['label'] }}</span> {{ $b['range'] }}@if(!$loop->last)<br>@endif @endforeach
                        </div>
                    </div>
                </td>
                <td style="width: 2%;"></td>
                {{-- Dysbiosis --}}
                <td style="width: 32%; vertical-align: top;">
                    <div style="background-color: #FAF8FF; border: 2px solid #4654A4; padding: 14px; text-align: center;">
                        <div style="font-size: 11px; color: #55505A; font-weight: bold; margin-bottom: 6px;">Dysbiosis Pattern Score</div>
                        <div style="font-size: 34px; font-weight: bold; color: {{ $dybColor }};">{{ $dyb }}</div>
                        <div style="font-size: 11px; font-weight: bold; color: {{ $dybColor }}; margin-top: 2px;">{{ $dybLabel }}</div>
                        <div style="font-size: 9px; color: #55505A; margin-top: 8px; line-height: 1.7;">
                            @foreach(ReportContent::dysbiosisLegend() as $b)<span style="color:{{ $toneHex[$b['tone']] }}; font-weight:bold;">{{ $b['label'] }}</span> {{ $b['range'] }}@if(!$loop->last)<br>@endif @endforeach
                        </div>
                    </div>
                </td>
            </tr>
        </table>

        {{-- Diversity gradient slider --}}
        <div style="border-top: 1px solid #eeeeee; margin-top: 18px; padding-top: 16px; text-align: center;">
            <div style="font-size: 11px; color: #55505A; font-weight: bold; text-transform: uppercase; letter-spacing: 1px;">Diversity Score</div>
            <div style="font-size: 30px; font-weight: bold; color: {{ $dsColor }}; margin: 2px 0;">{{ $ds }}</div>
            <div style="font-size: 12px; font-weight: bold; color: {{ $dsColor }}; margin-bottom: 8px;">{{ $dsLabel }}</div>
            <div style="text-align: center;">{!! ChartSvg::slider($dsPercent) !!}</div>
            <table style="width: 520px; margin: 4px auto 0 auto;" cellspacing="0" cellpadding="0">
                @php $dLow = ReportContent::num(ReportContent::DIVERSITY_LOW_MAX); $dHigh = ReportContent::num(ReportContent::diversityHighMin()); @endphp
                <tr>
                    <td style="text-align: left; font-size: 10px; color: #dc2626; font-weight: bold;">Low (&lt;{{ $dLow }})</td>
                    <td style="text-align: center; font-size: 10px; color: #d97706; font-weight: bold;">Medium ({{ $dLow }}-{{ $dHigh }})</td>
                    <td style="text-align: right; font-size: 10px; color: #16a34a; font-weight: bold;">High (&gt;{{ $dHigh }})</td>
                </tr>
            </table>
        </div>
    </div>
</div>

{{-- ================================================================ --}}
{{-- RETEST PROGRESS (linked retests only) --}}
{{-- PDF equivalent of the web "Retest Progress" section (show.blade.php).
     Renders ENTIRELY from the frozen retest_comparison snapshot — no AI, no
     recalculation — and only for a report linked to an earlier one as its
     retest. On a normal report nothing renders and the PDF is unchanged.
     DomPDF-safe: tables + fixed widths + inline-block, never flex/grid;
     reuses the Microbiome Overview card + section chrome. --}}
{{-- ================================================================ --}}
@php
    $retestData = ($report->isRetest() && !empty($report->retest_comparison))
        ? $report->retest_comparison
        : null;
@endphp
@if($retestData)
@php
    // Effective overview = the frozen figures with any MANUAL override overlaid
    // (Report::retestOverviewEffective). Blank overrides leave the computed values; bands
    // below still derive from the numbers shown, so a typed number and its band agree.
    $rtOverview = $report->retestOverviewEffective();
    $rtOrig = $rtOverview['original'] ?? [];
    $rtRe   = $rtOverview['retest'] ?? [];

    // Band words via the SAME ReportContent helpers the web section uses (no new
    // thresholds); $toneHex (tone → hex) is already defined in the header @php.
    $rtDivOrig = (float) ($rtOrig['diversity'] ?? 0);
    $rtDivRe   = (float) ($rtRe['diversity'] ?? 0);
    $rtSrOrig  = (float) ($rtOrig['species_richness'] ?? 0);
    $rtSrRe    = (float) ($rtRe['species_richness'] ?? 0);
    $rtFbOrig  = (float) ($rtOrig['firmicutes_bacteroidetes_ratio'] ?? 0);
    $rtFbRe    = (float) ($rtRe['firmicutes_bacteroidetes_ratio'] ?? 0);

    $rtCards = [
        [
            'title' => 'Diversity (Shannon)',
            'caption' => 'Higher is generally healthier.',
            'origVal' => ReportContent::num($rtDivOrig),
            'reVal' => ReportContent::num($rtDivRe),
            'origBand' => ReportContent::diversityBand($rtDivOrig),
            'reBand' => ReportContent::diversityBand($rtDivRe),
        ],
        [
            'title' => 'Species detected',
            'caption' => 'Number of distinct species found.',
            'origVal' => (string) (int) $rtSrOrig,
            'reVal' => (string) (int) $rtSrRe,
            'origBand' => ReportContent::richnessBand($rtSrOrig),
            'reBand' => ReportContent::richnessBand($rtSrRe),
        ],
        [
            'title' => 'Dysbiosis (F/B ratio)',
            'caption' => 'Firmicutes to Bacteroidetes balance.',
            'origVal' => ReportContent::num($rtFbOrig),
            'reVal' => ReportContent::num($rtFbRe),
            'origBand' => ReportContent::dysbiosisBand($rtFbOrig),
            'reBand' => ReportContent::dysbiosisBand($rtFbRe),
        ],
    ];

    // Major groups: PHYLA only, present at >= 1% in either test, ordered by the
    // larger of the two; first three are the headline shifts.
    $rtPhyla = collect($retestData['taxa']['phylum'] ?? [])
        ->filter(fn ($p) => ((float) ($p['original_pct'] ?? 0)) >= 1.0 || ((float) ($p['retest_pct'] ?? 0)) >= 1.0)
        ->sortByDesc(fn ($p) => max((float) ($p['original_pct'] ?? 0), (float) ($p['retest_pct'] ?? 0)))
        ->values();
    $rtMainShifts = $rtPhyla->take(3)->values();
    $rtOtherGroups = $rtPhyla->slice(3)->values();

    // Arrows rendered in DejaVu Sans (see .rt-arrow) so DomPDF shows a real glyph, not "?".
    $rtArrow = [
        'up' => '<span class="rt-arrow">&uarr;</span>',
        'down' => '<span class="rt-arrow">&darr;</span>',
        'flat' => '<span class="rt-arrow">&rarr;</span>',
    ];
    // The PDF's own accent (used for card borders throughout) — the retest value is
    // emphasised in it, matching the document rather than the web view's teal.
    $rtAccent = '#4654A4';

    // Six specialists read from the frozen snapshot; status is rule-based against the
    // config ranges (no re-parsing). Tone → hex extends the shared $toneHex with the
    // 'accent'/'muted' status tones, WITHOUT mutating the global map.
    $rtSpecialists = ReportContent::specialistRecovery($retestData);
    $rtToneHex = $toneHex + ['accent' => $rtAccent, 'muted' => '#9aa3ad'];

    // Key Changes: edited copy when present, else the snapshot default (Report::keyChanges).
    $rtKeyChanges = $report->keyChanges();

    // AI retest summary (step 10a; editable in 10b): conclusion headlines the section,
    // the five parts render after the data blocks. Each only when non-empty.
    $retestSummary = is_array($report->retest_summary) ? $report->retest_summary : [];
    $rtConclusion = trim((string) ($retestSummary['conclusion'] ?? ''));
    $rtSummaryParts = [
        ['label' => 'Where we started', 'text' => trim((string) ($retestSummary['started'] ?? ''))],
        ['label' => 'What has improved', 'text' => trim((string) ($retestSummary['improved'] ?? ''))],
        ['label' => 'What still needs attention', 'text' => trim((string) ($retestSummary['attention'] ?? ''))],
        ['label' => 'What this means', 'text' => trim((string) ($retestSummary['meaning'] ?? ''))],
    ];
    // "What we recommend next": DETERMINISTIC plan sentence (live, never stored) above the
    // AI's plan-agnostic prose.
    $rtRecommendSentence = $report->retestRecommendedPlanSentence();
    $rtRecommendProse = trim((string) ($retestSummary['recommend'] ?? ''));
    $rtHasRecommend = ($rtRecommendSentence !== '' || $rtRecommendProse !== '');
    $rtHasSummaryParts = $rtHasRecommend || collect($rtSummaryParts)->contains(fn ($p) => $p['text'] !== '');
@endphp
<div style="page-break-before: always;"></div>
{{-- This section is intentionally TALLER than one page (overview, key changes, major
     groups, specialist recovery, summary). The shared .section rule sets
     page-break-inside: avoid, which on an over-tall block makes DomPDF reserve a page
     it can't fill and emit a BLANK page before overflowing. Override to `auto` here so
     the content flows across pages naturally; inner blocks keep their own avoids. --}}
<div class="section" style="page-break-inside: auto;">
    <div class="section-bar">Retest Progress</div>
    <div class="section-body">
        {{-- AI summary CONCLUSION — short headline at the top of the retest section. --}}
        @if($rtConclusion !== '')
        <p style="font-size: 15px; font-weight: bold; color: #301C47; line-height: 1.4; margin: 0 0 14px;">{{ $rtConclusion }}</p>
        @endif

        <p style="font-size: 12px; color: #55505A; line-height: 1.6; margin: 0 0 14px;">This is a follow-up test. The figures below compare your dog's original results with this retest, so you can see how the microbiome has changed.</p>

        {{-- 1. OVERVIEW — three cards, original &rarr; retest (retest emphasised). --}}
        <table style="width: 100%; table-layout: fixed;" cellspacing="0" cellpadding="0">
            <tr>
                @foreach($rtCards as $card)
                    @if(!$loop->first)<td style="width: 2%;"></td>@endif
                    <td style="width: 32%; vertical-align: top;">
                        <div style="background-color: #FAF8FF; border: 2px solid {{ $rtAccent }}; padding: 14px; text-align: center;">
                            <div style="font-size: 11px; color: #55505A; font-weight: bold; margin-bottom: 8px;">{{ $card['title'] }}</div>
                            <table style="width: 100%;" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td style="width: 42%; vertical-align: middle; text-align: center;">
                                        <div style="font-size: 20px; font-weight: bold; color: #9aa3ad;">{{ $card['origVal'] }}</div>
                                        <div style="font-size: 9px; font-weight: bold; color: {{ $toneHex[$card['origBand']['tone']] }}; margin-top: 2px;">{{ $card['origBand']['label'] }}</div>
                                    </td>
                                    <td style="width: 16%; vertical-align: middle; text-align: center; font-size: 16px; color: #c9ced6;"><span class="rt-arrow">&rarr;</span></td>
                                    <td style="width: 42%; vertical-align: middle; text-align: center;">
                                        <div style="font-size: 26px; font-weight: bold; color: {{ $rtAccent }};">{{ $card['reVal'] }}</div>
                                        <div style="font-size: 9px; font-weight: bold; color: {{ $toneHex[$card['reBand']['tone']] }}; margin-top: 2px;">{{ $card['reBand']['label'] }}</div>
                                    </td>
                                </tr>
                            </table>
                            <div style="font-size: 9px; color: #55505A; margin-top: 8px; line-height: 1.5;">{{ $card['caption'] }}</div>
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>
        <div style="font-size: 9px; color: #9aa3ad; text-align: center; margin-top: 4px;">Original <span class="rt-arrow">&rarr;</span> retest</div>

        {{-- 1b. KEY CHANGES — biggest movers from Report::keyChanges (edited copy or the
             snapshot default). Two boxes: "New priorities" (increases, amber labels) and
             "Improved" (decreases, green labels). Fixed DomPDF-safe two-column table. --}}
        @if($rtKeyChanges && (!empty($rtKeyChanges['increases']) || !empty($rtKeyChanges['decreases'])))
        @php
            $rtKcBoxes = [
                ['label' => 'New priorities', 'rows' => $rtKeyChanges['increases'] ?? [], 'hex' => '#d97706'],
                ['label' => 'Improved',       'rows' => $rtKeyChanges['decreases'] ?? [], 'hex' => '#16a34a'],
            ];
        @endphp
        <table style="width: 100%; table-layout: fixed; margin-top: 16px;" cellspacing="0" cellpadding="0">
            <tr>
                @foreach($rtKcBoxes as $box)
                    @if(!$loop->first)<td style="width: 4%;"></td>@endif
                    <td style="width: 48%; vertical-align: top;">
                        @if(!empty($box['rows']))
                        <div style="background-color: #ffffff; border: 1px solid #e6e6ea; padding: 14px;">
                            <div style="font-size: 13px; font-weight: bold; color: #301C47; margin-bottom: 8px;">{{ $box['label'] }}</div>
                            <table style="width: 100%;" cellspacing="0" cellpadding="0">
                                @foreach($box['rows'] as $row)
                                    <tr>
                                        <td style="padding: 5px 0; border-bottom: 1px solid #f0f0f2; vertical-align: middle;">
                                            <div style="font-size: 11px; font-weight: bold; color: #301C47;">{{ $row['name'] }}</div>
                                            <div style="font-size: 9px; font-weight: bold; color: {{ $box['hex'] }}; margin-top: 1px;">{{ $row['label'] }}</div>
                                        </td>
                                        <td style="font-size: 11px; text-align: right; padding: 5px 0; border-bottom: 1px solid #f0f0f2; vertical-align: middle; white-space: nowrap;">
                                            <span style="color: #9aa3ad;">{{ ReportContent::num($row['original_pct']) }}%</span>
                                            <span style="color: #c9ced6;" class="rt-arrow">&nbsp;&rarr;&nbsp;</span>
                                            <span style="font-weight: bold; color: {{ $rtAccent }};">{{ ReportContent::num($row['retest_pct']) }}%</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
        @endif

        {{-- 2. MAJOR GROUPS — phyla only, original% &rarr; retest% + direction. --}}
        @if($rtPhyla->isNotEmpty())
        @php
            $rtGroupBoxes = [
                ['label' => 'Main community shifts', 'rows' => $rtMainShifts],
                ['label' => 'Other important groups', 'rows' => $rtOtherGroups],
            ];
        @endphp
        <table style="width: 100%; table-layout: fixed; margin-top: 16px;" cellspacing="0" cellpadding="0">
            <tr>
                @foreach($rtGroupBoxes as $box)
                    @if(!$loop->first)<td style="width: 4%;"></td>@endif
                    <td style="width: 48%; vertical-align: top;">
                        @if($box['rows']->isNotEmpty())
                        <div style="background-color: #ffffff; border: 1px solid #e6e6ea; padding: 14px;">
                            <div style="font-size: 13px; font-weight: bold; color: #301C47; margin-bottom: 8px;">{{ $box['label'] }}</div>
                            <table style="width: 100%;" cellspacing="0" cellpadding="0">
                                @foreach($box['rows'] as $p)
                                    <tr>
                                        <td style="font-size: 11px; font-weight: bold; color: #301C47; padding: 4px 0; border-bottom: 1px solid #f0f0f2; vertical-align: middle;">{{ $p['name'] }}</td>
                                        <td style="font-size: 11px; text-align: right; padding: 4px 0; border-bottom: 1px solid #f0f0f2; vertical-align: middle; white-space: nowrap;">
                                            <span style="color: #9aa3ad;">{{ ReportContent::num($p['original_pct']) }}%</span>
                                            <span style="color: #c9ced6;" class="rt-arrow">&nbsp;&rarr;&nbsp;</span>
                                            <span style="font-weight: bold; color: {{ $rtAccent }};">{{ ReportContent::num($p['retest_pct']) }}%</span>
                                            <span style="color: #9aa3ad;">&nbsp;{!! $rtArrow[$p['direction']] ?? '' !!}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
        @endif

        {{-- 3. SPECIALIST RECOVERY — six key beneficial genera vs their target ranges,
             with a rule-based status. Fixed DomPDF-safe table. The heading + table are
             wrapped in page-break-inside: avoid so the header stays with its rows, and
             each body <tr> also avoids a break so no single row is orphaned onto the
             next page; a <thead> keeps the column header attached to the body. --}}
        <div style="page-break-inside: avoid;">
            <div style="font-size: 14px; font-weight: bold; color: #301C47; margin: 18px 0 2px;">Specialist recovery</div>
            <div style="font-size: 11px; color: #55505A; margin: 0 0 8px;">How six key beneficial bacteria compare with their target ranges on this retest.</div>
            <table style="width: 100%; table-layout: fixed;" cellspacing="0" cellpadding="0">
                <thead>
                    <tr>
                        <th style="width: 26%; text-align: left; font-size: 9px; color: #55505A; text-transform: uppercase; letter-spacing: 0.5px; padding: 0 0 6px; border-bottom: 1px solid #d9d9df;">Specialist</th>
                        <th style="width: 14%; text-align: right; font-size: 9px; color: #55505A; text-transform: uppercase; letter-spacing: 0.5px; padding: 0 0 6px; border-bottom: 1px solid #d9d9df;">Original</th>
                        <th style="width: 14%; text-align: right; font-size: 9px; color: #55505A; text-transform: uppercase; letter-spacing: 0.5px; padding: 0 0 6px; border-bottom: 1px solid #d9d9df;">Retest</th>
                        <th style="width: 18%; text-align: center; font-size: 9px; color: #55505A; text-transform: uppercase; letter-spacing: 0.5px; padding: 0 0 6px; border-bottom: 1px solid #d9d9df;">Target</th>
                        <th style="width: 28%; text-align: right; font-size: 9px; color: #55505A; text-transform: uppercase; letter-spacing: 0.5px; padding: 0 0 6px; border-bottom: 1px solid #d9d9df;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rtSpecialists as $sp)
                        <tr style="page-break-inside: avoid;">
                            <td style="font-size: 11px; font-weight: bold; color: #301C47; padding: 6px 0; border-bottom: 1px solid #f0f0f2; vertical-align: middle;">{{ $sp['name'] }}</td>
                            <td style="font-size: 11px; text-align: right; color: #9aa3ad; padding: 6px 0; border-bottom: 1px solid #f0f0f2; vertical-align: middle;">{{ number_format($sp['original_pct'], 2) }}%</td>
                            <td style="font-size: 11px; text-align: right; font-weight: bold; color: {{ $rtAccent }}; padding: 6px 0; border-bottom: 1px solid #f0f0f2; vertical-align: middle;">{{ number_format($sp['retest_pct'], 2) }}%</td>
                            <td style="font-size: 10px; text-align: center; color: #55505A; padding: 6px 0; border-bottom: 1px solid #f0f0f2; vertical-align: middle;">{{ number_format($sp['target_low'], 1) }}&ndash;{{ number_format($sp['target_high'], 1) }}%</td>
                            <td style="font-size: 11px; text-align: right; font-weight: bold; color: {{ $rtToneHex[$sp['status']['tone']] ?? '#9aa3ad' }}; padding: 6px 0; border-bottom: 1px solid #f0f0f2; vertical-align: middle; white-space: nowrap;">{!! $rtArrow[$sp['direction']] ?? '' !!} {{ $sp['status']['label'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- 4. RETEST SUMMARY — the AI's five parts, after the four data blocks. Each only
             when non-empty; the whole block only when any part has text. DomPDF-safe. --}}
        @if($rtHasSummaryParts)
        <div style="font-size: 14px; font-weight: bold; color: #301C47; margin: 18px 0 8px;">Retest summary</div>
        @foreach($rtSummaryParts as $part)
            @if($part['text'] !== '')
            <div style="margin: 0 0 10px;">
                <div style="font-size: 11px; font-weight: bold; color: #301C47; margin: 0 0 2px;">{{ $part['label'] }}</div>
                <p style="font-size: 12px; color: #55505A; line-height: 1.6; margin: 0;">{{ $part['text'] }}</p>
            </div>
            @endif
        @endforeach
        {{-- What we recommend next: deterministic plan sentence (live, never stored) above
             the AI's plan-agnostic prose. --}}
        @if($rtHasRecommend)
        <div style="margin: 0 0 10px;">
            <div style="font-size: 11px; font-weight: bold; color: #301C47; margin: 0 0 2px;">What we recommend next</div>
            @if($rtRecommendSentence !== '')
                <p style="font-size: 12px; color: #55505A; line-height: 1.6; margin: 0; font-weight: bold;">{{ $rtRecommendSentence }}</p>
            @endif
            @if($rtRecommendProse !== '')
                <p style="font-size: 12px; color: #55505A; line-height: 1.6; margin: {{ $rtRecommendSentence !== '' ? '4px 0 0' : '0' }};">{{ $rtRecommendProse }}</p>
            @endif
        </div>
        @endif
        @endif
    </div>
</div>
@endif

{{-- ================================================================ --}}
{{-- SECTION 7: YOUR DOG VS HEALTHY MICROBIOME --}}
{{-- ================================================================ --}}
{{-- NO standalone `page-break-before` div here. This section is TALLER than one page
     (two pie charts + legends + the phylum-distribution donut) and keeps the shared
     .section page-break-inside: avoid. A forced break BEFORE an over-tall avoid block
     makes DomPDF reserve a page it can't fill and emit a BLANK (header/footer-only)
     page in between. Because the block is too tall to fit after the retest content, it
     paginates onto its own fresh page on its own — so it still starts cleanly on a new
     page, with no empty page before it. The page-break-before is on the .section below
     instead, which carries the break WITHOUT a separate empty forced-break element. --}}
@if(count($phylumData) > 0)
<div class="section" style="page-break-before: always;">
    <div class="section-bar">Your Dog vs Healthy Microbiome</div>
    <div class="section-body">
        {{-- How to read these charts (Carol's explainer, verbatim; mirrors the web). --}}
        <div style="margin-bottom: 16px;">
            <h3 style="margin-bottom: 6px;">How to read these charts</h3>
            <p style="font-size: 12px; color: #55505A; line-height: 1.6; margin: 0 0 8px;">The Healthy Dog pie chart shows the average relative abundance of each bacterial phylum found across our reference group of 200 healthy dogs. This is a comparison profile, not a set of targets or scoring cut-offs. Individual healthy dogs naturally vary, so your dog's microbiome does not need to match the healthy-dog pie chart exactly.</p>
            <p style="font-size: 12px; color: #55505A; line-height: 1.6; margin: 0 0 8px;">The phylum pages later in the report use separate low, optimal and high thresholds to assess each bacterial group. This means a result may differ from the healthy-dog average while still remaining within a commonly observed range.</p>
            <p style="font-size: 12px; color: #55505A; line-height: 1.6; margin: 0;">The pie charts provide an overall comparison. The later results pages and Veterinary Summary explain which findings are most relevant to your dog.</p>
        </div>
        <table style="width: 100%;" cellspacing="0" cellpadding="0">
            <tr>
                {{-- Healthy Dog pie --}}
                <td style="width: 48%; vertical-align: top; text-align: center;">
                    <div style="font-size: 14px; font-weight: bold; color: #301C47; margin-bottom: 10px;">Healthy Dog</div>
                    <div style="text-align: center;">{!! ChartSvg::pie($healthyDog) !!}</div>
                    @include('report.partials.pdf-phylum-legend', ['rows' => $healthyDog])
                    <div style="font-size: 10px; color: #55505A; line-height: 1.5; margin-top: 10px; text-align: left;"><b style="color: #301C47;">Reference average:</b> Based on the mean microbiome profile of 200 healthy dogs. This is a comparison figure, not an individual target.</div>
                </td>
                <td style="width: 4%;"></td>
                {{-- Your Dog pie --}}
                <td style="width: 48%; vertical-align: top; text-align: center;">
                    <div style="font-size: 14px; font-weight: bold; color: #301C47; margin-bottom: 10px;">Your Dog</div>
                    <div style="text-align: center;">{!! ChartSvg::pie($top6) !!}</div>
                    @include('report.partials.pdf-phylum-legend', ['rows' => $top6])
                    <div style="font-size: 10px; color: #55505A; line-height: 1.5; margin-top: 10px; text-align: left;"><b style="color: #301C47;">Your dog's profile:</b> The measured relative abundance of each phylum in this sample.</div>
                </td>
            </tr>
        </table>

        {{-- Phylum Distribution donut --}}
        <div style="border-top: 1px solid #eeeeee; margin-top: 18px; padding-top: 16px;">
            <div style="font-size: 14px; font-weight: bold; color: #301C47; text-align: center; margin-bottom: 10px;">Phylum Distribution</div>
            <table style="width: 100%;" cellspacing="0" cellpadding="0">
                <tr>
                    <td style="width: 45%; text-align: center; vertical-align: middle;">{!! ChartSvg::pie($top6, 0.62) !!}</td>
                    <td style="width: 55%; vertical-align: middle;">
                        @include('report.partials.pdf-phylum-legend', ['rows' => $top6])
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>
@endif

{{-- ================================================================ --}}
{{-- SECTION 8: MICROBIOME CLASSIFICATION --}}
{{-- ================================================================ --}}
<div class="section">
    <div class="section-bar">Microbiome Classification</div>
    <div class="section-body">
        @php
            $classCards = [
                ['name' => 'Stable', 'border' => '#22c55e', 'text' => '#16a34a', 'active' => '#dcfce7', 'desc' => 'Core bacteria present at healthy levels'],
                ['name' => 'Imbalanced', 'border' => '#f59e0b', 'text' => '#d97706', 'active' => '#fef3c7', 'desc' => 'Core bacteria present but at levels that may impact gut health'],
                ['name' => 'Imbalanced & Depleted', 'border' => '#ef4444', 'text' => '#dc2626', 'active' => '#fee2e2', 'desc' => 'Key beneficial bacteria low or missing'],
            ];
        @endphp
        <table style="width: 100%; margin-bottom: 14px;" cellspacing="0" cellpadding="0">
            <tr>
                @foreach($classCards as $card)
                    @php
                        // EXACT match, never a substring: "Imbalanced" is a prefix of
                        // "Imbalanced & Depleted", so a partial match would light up both.
                        $isActive = $classification === $card['name'];
                    @endphp
                    {{-- The card box lives on the <td> itself, NOT on an inner div. The
                         box used to be a div sized to its own content: the "Imbalanced"
                         copy is the longest and wraps to two lines, so that card rendered
                         ~9pt TALLER than the other two in EVERY report and read as the
                         selected one (the client's bug). Cells in a table row share the
                         row's height, so putting the box on the td equalises all three.
                         The web has never had this — its CSS grid stretches items to
                         equal height. Font size/weight are IDENTICAL for all three cards;
                         only colour changes, so nothing but the ACTIVE card is emphasised
                         (mirrors the web dimming inactive cards, which DomPDF can't do
                         via opacity). --}}
                    <td style="width: 32%; vertical-align: top; background-color: {{ $isActive ? $card['active'] : '#FAF8FF' }}; border-top: 4px solid {{ $isActive ? $card['border'] : '#d8d5e0' }}; border-left: 1px solid #e6e6ea; border-right: 1px solid #e6e6ea; border-bottom: 1px solid #e6e6ea; padding: 12px; text-align: center;">
                        <div style="font-size: 14px; font-weight: bold; color: {{ $isActive ? $card['text'] : '#8b8794' }};">{{ $card['name'] }}</div>
                        <div style="font-size: 10px; color: {{ $isActive ? '#55505A' : '#9995a3' }}; margin-top: 4px;">{{ $card['desc'] }}</div>
                    </td>
                    @if(!$loop->last)<td style="width: 2%;"></td>@endif
                @endforeach
            </tr>
        </table>

        @php
            $activeCard = collect($classCards)->firstWhere('name', $classification)
                ?? ['active' => '#FAF8FF', 'border' => '#cccccc', 'text' => '#55505A', 'desc' => ''];
        @endphp
        <div style="background-color: {{ $activeCard['active'] }}; border: 2px solid {{ $activeCard['border'] }}; padding: 14px; text-align: center;">
            <div style="font-size: 11px; color: #55505A;">Your Dog's Classification:</div>
            <div style="font-size: 22px; font-weight: bold; color: {{ $activeCard['text'] }}; margin-top: 4px;">{{ $classification }}</div>
            @if(!empty($activeCard['desc']))
                <div style="font-size: 11px; color: {{ $activeCard['text'] }}; margin-top: 4px;">{{ $activeCard['desc'] }}</div>
            @endif
        </div>
    </div>
</div>

{{-- ================================================================ --}}
{{-- SECTION 9: KEY MICROBES (one page each) --}}
{{-- ================================================================ --}}
@foreach($microbes as $microbe)
<div style="page-break-before: always;"></div>
<div class="section">
    <div class="section-bar">{{ $microbe['name'] }}</div>
    <div class="section-body">
        <table style="width: 100%; margin-bottom: 14px;" cellspacing="0" cellpadding="0">
            <tr>
                <td style="width: 48%; vertical-align: top;">
                    <div style="font-size: 12px; font-weight: bold; color: #301C47; margin-bottom: 6px;">Key Functions</div>
                    <ul style="padding-left: 16px; line-height: 1.7;">
                        @foreach($microbe['functions'] as $fn)
                            <li>{{ $fn }}</li>
                        @endforeach
                    </ul>
                </td>
                <td style="width: 4%;"></td>
                <td style="width: 48%; vertical-align: top;">
                    <div style="font-size: 12px; font-weight: bold; color: #301C47; margin-bottom: 6px;">Key Considerations</div>
                    <ul style="padding-left: 16px; line-height: 1.7;">
                        @foreach($microbe['considerations'] as $con)
                            <li>{{ $con }}</li>
                        @endforeach
                    </ul>
                </td>
            </tr>
        </table>

        @if($microbe['interpretation'])
            <p style="margin-bottom: 14px;">{{ $microbe['interpretation'] }}</p>
        @endif

        {{-- Range bar chart (div columns; DomPDF renders block backgrounds fine) --}}
        @php
            // Brand palette, shade = level (darker = higher, lighter = lower) — no
            // red/amber alarm colours. Matches the web Chart.js bars exactly.
            //   High  → #31356E (darkest indigo)   Target → #2D8BBA (medium blue)
            //   Low   → #6CE5E8 (light cyan)        Your Pet → #4168D5 (distinct blue)
            $barItems = [
                ['label' => 'Target', 'value' => $microbe['target'], 'color' => '#2D8BBA'],
                ['label' => 'High', 'value' => $microbe['high'], 'color' => '#31356E'],
                ['label' => 'Low', 'value' => $microbe['low'], 'color' => '#6CE5E8'],
                ['label' => 'Your Pet', 'value' => $microbe['value'], 'color' => '#4168D5'],
            ];
            $maxBarVal = max($microbe['target'], $microbe['high'], $microbe['low'], $microbe['value'], 1);
        @endphp
        <table style="width: 100%; margin-top: 10px;" cellspacing="0" cellpadding="0">
            <tr>
                @foreach($barItems as $bar)
                    <td style="width: 25%; text-align: center; padding: 2px 4px; font-size: 10px; font-weight: bold; color: #55505A; vertical-align: bottom;">{{ $bar['value'] }}%</td>
                @endforeach
            </tr>
            <tr>
                @foreach($barItems as $bar)
                    @php $barHeight = max(round(($bar['value'] / $maxBarVal) * 120), 4); @endphp
                    <td style="width: 25%; text-align: center; padding: 2px 4px; vertical-align: bottom; height: 130px;">
                        <div style="background-color: {{ $bar['color'] }}; width: 32px; height: {{ $barHeight }}px; margin: 0 auto;"></div>
                    </td>
                @endforeach
            </tr>
            <tr>
                @foreach($barItems as $bar)
                    <td style="width: 25%; text-align: center; padding: 4px; font-size: 10px; color: #55505A; border-top: 1px solid #e6e6ea;">{{ $bar['label'] }}</td>
                @endforeach
            </tr>
        </table>

        <div style="background-color: #E3F0FF; border-left: 4px solid #4654A4; padding: 8px 14px; font-size: 10px; font-style: italic; color: #301C47; margin-top: 12px;">See Veterinary Summary for clinical interpretation and recommendations.</div>
    </div>
</div>
@endforeach

{{-- ================================================================ --}}
{{-- SECTION 10: DIRECT LINKS --}}
{{-- ================================================================ --}}
<div style="page-break-before: always;"></div>
<div class="section">
    <div class="section-bar">Direct Links Between Microbes and Health/Disease</div>
    <div class="section-body">
        <p>The following microbial patterns have been associated with specific health outcomes in dogs. These links provide insight into potential risks and underlying imbalances within your dog's gut microbiome.</p>
    </div>
</div>

{{-- ================================================================ --}}
{{-- SECTION 11: HEALTH INSIGHTS --}}
{{-- ================================================================ --}}
<div class="section">
    <div class="section-bar">Microbiome-Driven Health Insights</div>
    <div class="section-body">
        {{-- Stage 3: six consistent colour-coded cards (band + client comment),
             coloured PURELY by each insight's stored direction (tone) — favourable
             green, concern red, middle amber, so Gas & Digestive's LOW shows green.
             The former Gut Wall gauge + Low/Target/High legend are removed. The badge
             colour reuses $toneHex, the same map the diversity/richness bands use. --}}
        <table style="width: 100%;" cellspacing="0" cellpadding="0">
            @foreach(array_values($insights) as $i => $insight)
                @if($i % 2 === 0)<tr>@endif
                @php
                    // Reader-facing heading (Carol's wording); falls back to the
                    // structural label. Colour below still keys off the tone.
                    $label = ($insight['display_label'] ?? $insight['label']) ?: 'N/A';
                    // Tone → hex (shared with the diversity/richness/dysbiosis bands).
                    $badgeBgColor = $toneHex[$insight['tone']] ?? '#9ca3af';
                @endphp
                <td style="width: 48%; vertical-align: top; padding-bottom: 12px;">
                    <div style="border: 1px solid #e6e6ea; padding: 12px;">
                        <table style="width: 100%;" cellspacing="0" cellpadding="0">
                            <tr>
                                <td style="vertical-align: top;">
                                    <div style="font-size: 12px; font-weight: bold; color: #301C47;">{{ $insight['title'] }}</div>
                                    <div style="font-size: 9px; color: #55505A; margin-top: 3px;">{{ $insight['desc'] }}</div>
                                </td>
                                <td style="width: 78px; text-align: right; vertical-align: top;">
                                    <span style="background-color: {{ $badgeBgColor }}; color: #ffffff; padding: 3px 8px; font-weight: bold; font-size: 10px;">{{ $label }}</span>
                                </td>
                            </tr>
                        </table>
                        {{-- Measured driver value (same value the band was computed from);
                             omitted when 0 / absent (never "0%"). Mirrors the web card. --}}
                        @if(($insight['value'] ?? 0) > 0 && filled($insight['driver'] ?? null))
                            <div style="font-size: 9px; color: #55505A; margin-top: 6px;"><span style="font-weight: bold; color: #301C47;">Measured:</span> {{ $insight['driver'] }} {{ ReportContent::num($insight['value']) }}%</div>
                        @endif
                        @if(!empty($insight['comment']))
                            <div style="font-size: 9px; color: #33303a; margin-top: 8px; line-height: 1.5;">{{ $insight['comment'] }}</div>
                        @endif
                        {{-- Behaviour & Mood ONLY, HIGH (excess) state only — gated on the
                             card's own status ($insight['label'] === 'High'); mirrors the web.
                             18.6% is client display text, not a cutoff. --}}
                        @if(($insight['field'] ?? null) === 'score_behaviour_mood' && ($insight['label'] ?? null) === 'High')
                            <div style="font-size: 9px; color: #33303a; margin-top: 8px; line-height: 1.5;">Excess Firmicutes (healthy avg: 18.6%) disrupt the gut-brain axis by increasing harmful species</div>
                        @endif
                        @if(!empty($insight['shared_note']))
                            <div style="font-size: 8px; color: #55505A; font-style: italic; margin-top: 8px; padding-top: 6px; border-top: 1px solid #ececf0;">{{ $insight['shared_note'] }}</div>
                        @endif
                    </div>
                </td>
                @if($i % 2 === 0)<td style="width: 4%;"></td>@endif
                @if($i % 2 === 1 || $i === count($insights) - 1)
                    @if($i % 2 === 0)<td style="width: 48%;"></td>@endif
                    </tr>
                @endif
            @endforeach
        </table>
    </div>
</div>

{{-- ================================================================ --}}
{{-- SECTION 12: RECOMMENDED NEXT STEPS (phased plan) --}}
{{-- Mirrors the web view's plan section; legacy flat list is the fallback. --}}
{{-- Hidden (both this and the legacy fallback below) when hide_subscribe is set, --}}
{{-- consistent with the web report — the commercial plan/subscribe pitch is the --}}
{{-- only thing suppressed; the clinical findings above remain. --}}
{{-- ================================================================ --}}
@if(! $report->hide_subscribe && $report->plan_id && $report->steps->isNotEmpty())
@php
    // PDF shows only a COMPACT summary + a "view online" block. The full
    // step-by-step protocol, product cards and subscription checkout live on the
    // interactive online report (avoids the multi-page step/card pagination).
    $planName = $report->plan?->name ?: 'a tailored plan';
    $reportUrl = $report->report_url; // public /report/{public_token} URL (App\Models\Report::getReportUrlAttribute)
    // UTM-tagged variant for the clickable "view online" links (the visible text
    // URL stays clean/short; only the hrefs carry the tracking params).
    $reportUrlCta = \App\Support\Utm::report($reportUrl, 'report_share', 'pdf_view_online');

    // One-line descriptor: distinct "Phase N" labels + total step count.
    $phaseCount = collect($report->steps)
        ->map(fn ($s) => preg_match('/Phase\s*(\d+)/i', (string) $s->stage_label, $m) ? (int) $m[1] : null)
        ->filter()->unique()->count();
    $stepCount = $report->steps->count();

    $snapshot = $report->subscription_snapshot ?? [];
    $subsGlobalRaw = Setting::get(Setting::SUBSCRIPTIONS_ENABLED);
    $subsGloballyEnabled = blank($subsGlobalRaw) ? true : filter_var($subsGlobalRaw, FILTER_VALIDATE_BOOLEAN);
    $subAvailable = $subsGloballyEnabled && (bool) data_get($snapshot, 'available', false);
    $subPrice = data_get($snapshot, 'price');
    // Full (pre-subscription) price + saving label, to convey old→new in the clause.
    $subFullPrice = data_get($snapshot, 'full_price');
    $subSaving = data_get($snapshot, 'saving_label');

    // Precompute the one-line descriptor clauses (avoids inline @if in markup).
    $phaseClause = $phaseCount > 0
        ? ' — ' . $phaseCount . ' phase' . ($phaseCount === 1 ? '' : 's') . ' across ' . $stepCount . ' guided step' . ($stepCount === 1 ? '' : 's')
        : '';
    $savingClause = (filled($subSaving) && filled($subFullPrice))
        ? ' — ' . $subSaving . ' the usual ' . $subFullPrice
        : (filled($subSaving) ? ' — ' . $subSaving : '');
    // No-commerce (hide_commerce) reports — AND existing subscribers on a retest —
    // show the plan intro WITHOUT the subscription clause and without the "view plan
    // online / subscription" CTA below. A subscriber-upgrade case gets the static
    // upgrade line instead (rendered after the intro).
    $subClause = ($subAvailable && filled($subPrice) && ! $report->hide_commerce && ! $report->subscriberRetest())
        ? ' and available as a subscription from ' . $subPrice . $savingClause
        : '';
@endphp
<div style="page-break-before: always;"></div>
<div class="section">
    <div class="section-bar">Recommended Next Steps</div>
    <div class="section-body">
        {{-- Retest plan-change line: one factual comparison of the original report's plan
             to this retest's. Null (omitted) for a non-retest or unresolvable plan. --}}
        {{-- Suppressed for a subscriber retest: it would name the customer's previous
             plan, which we never do for an existing subscriber. --}}
        @php $planChangeLine = $report->subscriberRetest() ? null : $report->planChangeLine(); @endphp
        @if(filled($planChangeLine))
        <p style="font-weight: bold; color: #301C47; margin: 0 0 14px;">{{ $planChangeLine }}</p>
        @endif

        {{-- Biome Balance reassurance box — shown for a Biome Balance package customer
             (the PET-level biome_balance flag), INDEPENDENT of the no-commerce pricing
             toggle; mirrors the web callout. DomPDF-safe inline styles / table. --}}
        @if($report->pet?->biome_balance)
        {{-- Same look as the web box, DomPDF-safe: light-green fill, indigo (#4654A4)
             left accent via border-left on the td, green "Included programme" pill
             (inline-block), navy heading, three paragraphs. Solid borders (no shadow). --}}
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 18px; page-break-inside: avoid;" cellspacing="0" cellpadding="0">
            <tr>
                <td style="background-color: #F4FAF6; border: 1px solid #DCEBE2; border-left: 4px solid #4654A4; padding: 18px 20px;">
                    <div style="margin-bottom: 10px;"><span style="display: inline-block; background-color: #E7F3EC; color: #2F8F5B; font-size: 10px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; padding: 3px 10px; border-radius: 10px;">&#10003; Included programme</span></div>
                    <div style="font-size: 15px; font-weight: bold; color: #301C47; margin-bottom: 10px;">Your Biome Balance Programme</div>
                    <p style="font-size: 12px; color: #301C47; line-height: 1.6; margin: 0 0 9px;">As part of your Biome Balance programme, your recommended supplements are already included in your package.</p>
                    <p style="font-size: 12px; color: #301C47; line-height: 1.6; margin: 0 0 9px;">The protocol outlined below, including your supplements and your follow-up microbiome test kit, will be sent to you automatically. There is no need to purchase any of these products separately.</p>
                    <p style="font-size: 12px; color: #301C47; line-height: 1.6; margin: 0;">We will also contact you shortly to arrange your one-to-one consultation with our microbiologist, Dr Carol Hughes, to discuss your results and recommended plan.</p>
                </td>
            </tr>
        </table>
        @endif

        <p style="margin-bottom: 16px;">Based on {{ $petName }}'s microbiome results we've built a personalised protocol, <b style="color: #301C47;">{{ $planName }}</b>{{ $phaseClause }}, with products and dosing matched to {{ $petName }}'s results{{ $subClause }}.</p>

        {{-- Subscriber-upgrade case: a static line (no button, no price) in place of the
             subscription clause/CTA. Shown only when the retest recommends a different
             plan for a subscriber who is not a Biome Balance pet. --}}
        @if($report->isSubscriberUpgrade())
        <p style="margin-bottom: 16px; color: #301C47;"><b>A better plan is recommended for {{ $petName }}.</b> We'll be in touch about upgrading.</p>
        @endif

        {{-- The nutritionist recommendation sits BETWEEN the plan intro and the "view plan
             online" CTA — mirroring the web, where it now sits after the "Where to focus
             first" intro and before the first step box. The PDF has no per-phase cards
             (the full protocol lives on the online report). Same trigger + copy as before
             — only its position moved. The no-plan fallback below stays mutually exclusive. --}}
        @if($report->recommendsDietReview())
            @include('report.partials._diet-review-pdf')
        @endif

        {{-- Compact "view plan online" block; kept together on one page. Omitted on
             no-commerce (hide_commerce) reports and for an existing subscriber on a
             retest — it's the subscription CTA. --}}
        @if(! $report->hide_commerce && ! $report->subscriberRetest())
        <div style="page-break-inside: avoid; margin-top: 18px;">
            <table style="width: 100%; border-collapse: collapse;" cellspacing="0" cellpadding="0">
                <tr>
                    <td style="background-color: #301C47; padding: 26px 28px; vertical-align: middle;">
                        <div style="font-size: 11px; color: #A99CC4; text-transform: uppercase; letter-spacing: 2px; font-weight: bold; margin-bottom: 10px;">Your tailored plan is online</div>
                        <div style="font-size: 21px; font-weight: bold; color: #ffffff; margin-bottom: 10px;">View {{ $petName }}'s full plan &amp; subscription</div>
                        <div style="font-size: 11px; color: #cdbfe0; margin-bottom: 20px; line-height: 1.6;">The complete step-by-step protocol, recommended products with dosing, and one-click subscription are all available on {{ $petName }}'s secure online report.</div>
                        {{-- The button IS the clickable link to the online report (DomPDF
                             renders <a href> as a real link). The raw URL text that used to
                             sit below it was redundant + messy, so it's removed. --}}
                        <a href="{{ $reportUrlCta }}" style="background-color: #4654A4; color: #ffffff; font-size: 13px; font-weight: bold; text-decoration: none; padding: 12px 24px; display: inline-block;">View plan online &raquo;</a>
                    </td>
                </tr>
            </table>
        </div>
        @endif
    </div>
</div>

{{-- ================================================================ --}}
{{-- SECTION 12b: MICROBIOME RESTORATION (legacy flat list) --}}
{{-- Fallback only when the phased plan above is NOT rendered. --}}
{{-- ================================================================ --}}
@elseif(! $report->hide_subscribe && $report->catalogProducts->count() > 0)
<div style="page-break-before: always;"></div>
<div class="section">
    <div class="section-bar">Microbiome Restoration</div>
    <div class="section-body">
        <h3>Product Protocol</h3>
        <p>Based on your dog's microbiome analysis, a structured and phased approach is recommended.</p>

        @foreach($report->catalogProducts as $index => $product)
            <div style="border: 1px solid #e6e6ea; padding: 14px; margin-bottom: 12px; page-break-inside: avoid;">
                <div style="font-size: 10px; color: #4654A4; font-weight: bold; margin-bottom: 4px;">Step {{ $index + 1 }}</div>
                <div style="font-size: 13px; font-weight: bold; color: #301C47; margin-bottom: 4px;">{{ $product->name }}</div>
                @if($product->description)
                    <div style="font-size: 11px; color: #55505A; margin-bottom: 6px;">{{ $product->description }}</div>
                @endif
                @if($product->url)
                    <div style="font-size: 10px; color: #4654A4; word-break: break-all;">{{ $product->url }}</div>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endif

{{-- Nutritionist diet-review — NO-PLAN FALLBACK (mirrors the web). The block normally
     renders within Recommended Next Steps above, but that section only shows for a plan
     with steps (and when not hidden). For a QUALIFYING report with no plan/steps, render
     it here so it can never disappear. Mutually exclusive with the in-section placement;
     hide_subscribe stays suppressed, matching the existing behaviour. --}}
@if($report->recommendsDietReview() && ! $report->hide_subscribe && (! $report->plan_id || $report->steps->isEmpty()))
<div class="section">
    <div class="section-bar">Nutrition Support</div>
    <div class="section-body">
        @include('report.partials._diet-review-pdf')
    </div>
</div>
@endif

{{-- ================================================================ --}}
{{-- PERSONALISED DIET GUIDANCE — DomPDF-safe mirror of the web section --}}
{{-- (show.blade.php): tables + inline styles, no flex/grid. GATED on   --}}
{{-- the AI diet copy: the WHOLE section (incl. its page-break) renders  --}}
{{-- only when there is content, and is omitted entirely — no blank     --}}
{{-- page — when BOTH ai_diet_* are empty.                              --}}
{{-- ================================================================ --}}
@php
    // Same static timeline copy as the web view (kept in step by construction).
    $dietSteps = [
        ['Days 1–2 · Start with a pinch', "Add only a very small amount to your dog's usual food."],
        ['Days 3–4 · Increase slowly', 'Build gradually towards a quarter dose, then half the recommended dose.'],
        ['Days 5–7 · Reach the full dose', 'Increase to the full dose only if your dog remains comfortable and interested in food.'],
    ];
    // Step 3: AI-generated diet copy (snapshot). Gates the whole section below.
    $dietInclude = trim((string) $report->ai_diet_include);
    $dietAvoid = trim((string) $report->ai_diet_avoid);
@endphp
@if($dietInclude !== '' || $dietAvoid !== '')
{{-- page-break INSIDE the @if so an absent section never leaves a blank page. --}}
<div style="page-break-before: always;"></div>
<div class="section">
    <div class="section-bar">Your Dog's Personalised Diet Guidance</div>
    <div class="section-body">
        <p style="font-size: 12px; color: #55505A; margin: 0 0 16px; line-height: 1.6;">Using microbiome insight to identify what your dog may digest well, what may be less suitable, and how to introduce support safely.</p>

        {{-- Two-column AI section — EMPTY injection containers (Step 3). --}}
        <table style="width: 100%; border-collapse: collapse; page-break-inside: avoid;" cellspacing="0" cellpadding="0">
            <tr>
                <td style="width: 49%; vertical-align: top; background-color: #F3F8FC; border: 1px solid #D9E6F2; border-left: 4px solid #4654A4; padding: 16px 18px;">
                    <div style="font-size: 13px; font-weight: bold; color: #301C47; margin-bottom: 6px;">+ What your dog can digest</div>
                    <div style="font-size: 11px; color: #55505A; line-height: 1.6; margin-bottom: 12px;">This section will be interpreted from your dog's microbiome results and health notes.</div>
                    {{-- "can digest" copy. Partial case (only the other box has content)
                         → render NOTHING here (no placeholder). nl2br(e()) = XSS-safe. --}}
                    @if($dietInclude !== '')
                        <div style="border: 1px solid #E3F0FF; background-color: #ffffff; padding: 12px 14px; font-size: 11px; color: #55505A; line-height: 1.6;">{!! nl2br(e($dietInclude)) !!}</div>
                    @endif
                </td>
                <td style="width: 2%;">&nbsp;</td>
                <td style="width: 49%; vertical-align: top; background-color: #F3F8FC; border: 1px solid #D9E6F2; border-left: 4px solid #4654A4; padding: 16px 18px;">
                    <div style="font-size: 13px; font-weight: bold; color: #301C47; margin-bottom: 6px;">&ndash; What your dog should avoid</div>
                    <div style="font-size: 11px; color: #55505A; line-height: 1.6; margin-bottom: 12px;">This section will highlight foods or ingredients that may be less suitable for your dog's current microbiome.</div>
                    {{-- "avoid" copy. Partial case → render NOTHING here. XSS-safe. --}}
                    @if($dietAvoid !== '')
                        <div style="border: 1px solid #E3F0FF; background-color: #ffffff; padding: 12px 14px; font-size: 11px; color: #55505A; line-height: 1.6;">{!! nl2br(e($dietAvoid)) !!}</div>
                    @endif
                </td>
            </tr>
        </table>

        <h3 style="margin-top: 18px;">Diet and supplements work side by side to support gut health</h3>
        <p style="font-size: 12px; color: #4654A4; font-weight: bold; margin: 0 0 8px;">Introduce changes gradually so your dog's microbiome has time to adapt.</p>
        <p style="font-size: 12px; color: #55505A; line-height: 1.6; margin: 0 0 16px;">A new diet provides the daily foundation, while carefully selected supplements can support the specific areas identified in your dog's microbiome report. For the clearest response, avoid introducing several new products at the same time unless this has been recommended as part of your plan.</p>

        {{-- 3-step gradual-introduction timeline --}}
        <table style="width: 100%; border-collapse: collapse; page-break-inside: avoid;" cellspacing="0" cellpadding="0">
            <tr>
                @foreach($dietSteps as $i => $dietStep)
                    <td style="width: 32%; vertical-align: top; background-color: #ffffff; border: 1px solid #e6e6ea; padding: 14px 16px;">
                        <div style="width: 22px; height: 22px; background-color: #4654A4; color: #ffffff; font-weight: bold; font-size: 12px; text-align: center; line-height: 22px; margin-bottom: 8px;">{{ $i + 1 }}</div>
                        <div style="font-size: 12px; font-weight: bold; color: #301C47; margin-bottom: 4px;">{{ $dietStep[0] }}</div>
                        <div style="font-size: 11px; color: #55505A; line-height: 1.5;">{{ $dietStep[1] }}</div>
                    </td>
                    @if(! $loop->last)<td style="width: 2%;">&nbsp;</td>@endif
                @endforeach
            </tr>
        </table>

        {{-- Sensitive-dog callout --}}
        <div style="background-color: #FAF8FF; border: 1px solid #E3F0FF; border-left: 4px solid #4654A4; padding: 14px 16px; margin-top: 16px; page-break-inside: avoid;">
            <div style="font-size: 12px; font-weight: bold; color: #301C47; margin-bottom: 4px;">For dogs that are sensitive to change</div>
            <div style="font-size: 11px; color: #55505A; line-height: 1.6;">Introduce the supplement more gradually over two weeks. Monitor appetite, interest in food, behaviour and stool quality throughout the transition.</div>
        </div>

        {{-- Bone broth (Boil & Broth) — PDF static version. Same visibility gate as the
             web block (App\Support\BoneBroth::forReport): dysbiosis Low, no bone broth in
             plan, relevant flavour URL set. NO switcher and NO buy button on the PDF.
             Below the wording + recommendation, each available flavour's product is listed
             in the same plain-text convention as the other PDF product cards (name, price,
             short description, shop URL as text) — deliberately NOT an image card, so bone
             broth stays consistent with the image-less PDF plan products and adds no
             pagination risk. --}}
        @php $bb = \App\Support\BoneBroth::forReport($report); @endphp
        @if($bb)
        <div style="background-color: #F3F8FC; border: 1px solid #D9E6F2; border-left: 4px solid #4654A4; padding: 14px 16px; margin-top: 16px; page-break-inside: avoid;">
            <div style="font-size: 13px; font-weight: bold; color: #301C47; margin-bottom: 6px;">Bone broth from Boil &amp; Broth</div>
            <div style="font-size: 11px; color: #55505A; line-height: 1.6; margin-bottom: 8px;">{{ $bb['wording'] }}</div>
            <div style="font-size: 11px; color: #301C47; font-weight: bold; line-height: 1.6;">{{ $bb['recommendation'] }}</div>
            @foreach(['chicken', 'beef'] as $f)
                @if($bb[$f])
                    <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #D9E6F2; page-break-inside: avoid;">
                        <div style="font-size: 12px; font-weight: bold; color: #301C47; margin-bottom: 3px;">{{ $bb[$f]['name'] }}@if($bb[$f]['price'])<span style="font-weight: normal; color: #55505A;"> &mdash; &pound;{{ $bb[$f]['price'] }}</span>@endif</div>
                        @if($bb[$f]['description'])
                            <div style="font-size: 11px; color: #55505A; line-height: 1.6; margin-bottom: 4px;">{{ $bb[$f]['description'] }}</div>
                        @endif
                        <div style="font-size: 10px; color: #4654A4; word-break: break-all;">{{ $bb[$f]['url'] }}</div>
                    </div>
                @endif
            @endforeach
        </div>
        @endif

        <h3 style="margin-top: 18px;">What to watch for</h3>
        <p style="font-size: 12px; color: #55505A; line-height: 1.6; margin: 0 0 16px;">Loose stools can occur when introducing a new diet or supplement while the microbiome adjusts. This should be monitored alongside your dog's appetite, behaviour and interest in food. If symptoms are persistent, marked, or you are concerned at any point, please pause the new addition and contact us for guidance.</p>

        {{-- Important disclaimer --}}
        <div style="background-color: #FFFBEB; border: 1px solid #FDE68A; padding: 12px 14px; page-break-inside: avoid;">
            <div style="font-size: 11px; font-weight: bold; color: #92400e; margin-bottom: 4px;">Important</div>
            <div style="font-size: 11px; color: #92400e; line-height: 1.6;">Please use this information alongside guidance from your nutritionist or veterinary professional. These suggestions are intended to be built into a complete diet plan and should not be taken in isolation.</div>
        </div>
    </div>
</div>
@endif

{{-- ================================================================ --}}
{{-- SECTION 13: HELP AND CONTACTS --}}
{{-- ================================================================ --}}
<div style="page-break-before: always;"></div>
<div class="section">
    <div class="section-bar">Help and Contacts</div>
    <div class="section-body">
        {{-- Static report-text blocks: admin-editable in Settings → Report Text,
             resolved via ReportContent so the web report shows identical copy. --}}
        <h3>About This Report</h3>
        <p>{!! nl2br(e(ReportContent::reportAboutText())) !!}</p>

        <h3 style="margin-top: 16px;">Our Approach</h3>
        <ul style="padding-left: 18px; margin-bottom: 14px;">
            @foreach(ReportContent::reportApproachLines() as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>

        <h3>Support &amp; Next Steps</h3>
        <p>{!! nl2br(e(ReportContent::reportSupportText())) !!}</p>

        {{-- Static veterinary disclaimer: applies to ALL reports (first test and retest). --}}
        <h3 style="margin-top: 16px; border-top: 1px solid #e5e7eb; padding-top: 16px;">Important Veterinary Disclaimer</h3>
        <p>Your dog's gut microbiome provides valuable insights into their digestive health and overall wellbeing, but it represents only one part of their wider health picture. Microbiome analysis is not a substitute for veterinary examination, diagnosis or treatment. If you have any concerns about your dog's health, or they are showing signs of discomfort, distress, illness or pain, please seek advice from your veterinary surgeon promptly. At Biome4Pets, our aim is to support your dog's wellbeing through better understanding of their gut microbiome, working alongside, not replacing, professional veterinary care.</p>
    </div>
</div>

</body>
</html>
