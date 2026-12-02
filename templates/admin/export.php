<?php
/**
 * Data Export
 * Uaddara Basic School — SBA Management System
 *
 * One form, read top to bottom: what → which records → columns → format.
 * The "Your file" panel always shows what the download will contain (the
 * server counts the records as choices change), so nobody downloads an empty
 * or wrong file. On phones and tablets that panel is a bar pinned to the
 * bottom of the screen.
 *
 * Columns come from ExportController::COLUMNS / REQUIRED, so the page and the
 * downloaded file always match.
 */
$pageTitle = "Data Export";
require_once __DIR__ . '/../layout/header.php';

global $classes, $terms, $activeYearId, $exportPrefs;
$base  = defined('APP_BASE') ? APP_BASE : '';
$prefs = is_array($exportPrefs ?? null) ? $exportPrefs : [];

$types = [
    'students'   => ['title' => 'Students',    'desc' => 'Class lists with date of birth and parent contacts',
                     'one' => 'student', 'many' => 'students',
                     'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'],
    'staff'      => ['title' => 'Teachers',    'desc' => 'Contacts, form classes and subjects taught',
                     'one' => 'teacher', 'many' => 'teachers',
                     'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
    'results'    => ['title' => 'Results',     'desc' => 'Subject scores, totals and positions for one term',
                     'one' => 'student', 'many' => 'students',
                     'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
    'attendance' => ['title' => 'Attendance',  'desc' => 'Days present and absent for one term',
                     'one' => 'student', 'many' => 'students',
                     'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
    'sms'        => ['title' => 'SMS History', 'desc' => 'Every SMS sent and whether it arrived',
                     'one' => 'message', 'many' => 'messages',
                     'icon' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z'],
];

// Shown under the list: what this export contains, in one sentence
$typeHints = [
    'students'   => 'Shows each child\'s current class. Parent names and phones come from the linked parent accounts.',
    'staff'      => 'Form classes are for this school year. Subjects are for the current term.',
    'results'    => 'Classes not yet published are worked out from the latest scores and marked "Draft". Past terms use the class each child was in at the time.',
    'attendance' => 'Days absent are the term\'s school days minus days present. Past terms use the class each child was in at the time.',
    'sms'        => 'Every SMS the school has sent, newest first. Passwords and login codes are hidden.',
];

$selType = isset(ExportController::COLUMNS[$prefs['type'] ?? '']) ? $prefs['type'] : 'students';
$selFmt  = ($prefs['format'] ?? 'excel') === 'csv' ? 'csv' : 'excel';
$selStat = ($prefs['status'] ?? 'active') === 'all' ? 'all' : 'active';

$activeTermId = 0;
foreach ($terms as $t) { if ($t['is_active']) { $activeTermId = (int)$t['id']; break; } }
$selTerm = (int)($prefs['term_id'] ?? 0);
if (!in_array($selTerm, array_map('intval', array_column($terms, 'id')), true)) {
    $selTerm = $activeTermId ?: (int)($terms[0]['id'] ?? 0);
}

$jsData = [
    'classes'    => array_map(fn($c) => ['id' => (int)$c['id'], 'label' => $c['label'], 'level' => $c['level_name'], 'year' => (int)$c['academic_year_id']], $classes),
    'terms'      => array_map(fn($t) => ['id' => (int)$t['id'], 'year' => (int)$t['academic_year_id']], $terms),
    'activeYear' => (int)$activeYearId,
    'yearNames'  => array_column($terms, 'year_name', 'academic_year_id'),
    'classId'    => (int)($prefs['class_id'] ?? 0),
    'hints'      => $typeHints,
    'nouns'      => array_map(fn($t) => [$t['one'], $t['many']], $types),
];

$icon = fn(string $d, int $size = 20, string $extra = '') =>
    '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="' . $size . '" height="' . $size . '" aria-hidden="true"' . $extra . '><path stroke-linecap="round" stroke-linejoin="round" d="' . $d . '"/></svg>';
$infoIcon = 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z';
?>

<div class="xp-head">
    <h1 class="xp-title">Data Export</h1>
    <p class="xp-sub">Download school records as a spreadsheet, for reports, sharing and safekeeping.</p>
</div>

<form id="exportForm" class="xp-layout" action="<?= $base ?>/admin/export" method="POST" novalidate>
    <?= CSRF::field() ?>
    <input type="hidden" name="_action" value="generate_export">
    <input type="hidden" name="download_token" id="downloadToken" value="">

    <div class="card xp-main">

        <!-- What -->
        <fieldset class="xp-sec">
            <legend class="xp-h"><span class="xp-num" aria-hidden="true"></span>What do you want to export?</legend>
            <div class="xp-types">
                <?php foreach ($types as $key => $t): ?>
                <label class="xp-type<?= $key === $selType ? ' is-on' : '' ?>">
                    <input type="radio" name="export_type" value="<?= $key ?>" class="xp-radio" <?= $key === $selType ? 'checked' : '' ?>>
                    <span class="xp-dot" aria-hidden="true"></span>
                    <span class="xp-type-icon"><?= $icon($t['icon']) ?></span>
                    <span class="xp-type-text">
                        <span class="xp-type-title"><?= $t['title'] ?></span>
                        <span class="xp-type-desc"><?= $t['desc'] ?></span>
                    </span>
                </label>
                <?php endforeach; ?>
            </div>
            <p class="xp-note" id="typeHint"><?= $icon($infoIcon, 16) ?><span></span></p>
        </fieldset>

        <!-- Which records (hidden when there is nothing to choose) -->
        <section class="xp-sec" id="secFilters" aria-labelledby="hFilters">
            <h2 class="xp-h" id="hFilters"><span class="xp-num" aria-hidden="true"></span>Which records?</h2>
            <div class="xp-fields">
                <div class="xp-field hidden" id="filterTerm">
                    <label class="xp-label" for="termSelect">Term</label>
                    <select name="term_id" id="termSelect" class="form-control">
                        <?php foreach ($terms as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= (int)$t['id'] === $selTerm ? 'selected' : '' ?>><?= htmlspecialchars($t['year_name'] . ' · ' . $t['name']) ?><?= $t['is_active'] ? ' (current)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="xp-field" id="filterClass">
                    <label class="xp-label" for="classSelect">Class</label>
                    <select name="class_id" id="classSelect" class="form-control" aria-describedby="classYearNote">
                        <option value="all">All classes</option>
                    </select>
                    <p class="xp-help" id="classYearNote"></p>
                </div>

                <fieldset class="xp-field" id="filterStatus">
                    <legend class="xp-label">Who to include</legend>
                    <div class="xp-pills">
                        <label class="xp-pill<?= $selStat === 'active' ? ' is-on' : '' ?>">
                            <input type="radio" name="status" value="active" class="xp-radio" <?= $selStat === 'active' ? 'checked' : '' ?>>
                            <span class="xp-dot" aria-hidden="true"></span><span id="statusActive">Current only</span>
                        </label>
                        <label class="xp-pill<?= $selStat === 'all' ? ' is-on' : '' ?>">
                            <input type="radio" name="status" value="all" class="xp-radio" <?= $selStat === 'all' ? 'checked' : '' ?>>
                            <span class="xp-dot" aria-hidden="true"></span><span id="statusAll">Everyone</span>
                        </label>
                    </div>
                </fieldset>
            </div>
        </section>

        <!-- Columns: all are included unless the admin opens this and changes them -->
        <section class="xp-sec" aria-labelledby="hCols">
            <h2 class="xp-h" id="hCols"><span class="xp-num" aria-hidden="true"></span>Columns</h2>
            <details class="xp-cols" id="colsBox">
                <summary>
                    <span class="xp-cols-sum" id="colsSummary"></span>
                    <span class="xp-link">Choose columns<?= $icon('M19 9l-7 7-7-7', 16, ' class="xp-chev"') ?></span>
                </summary>
                <div class="xp-cols-body">
                    <div class="xp-cols-actions">
                        <button type="button" data-cols="all" class="xp-textbtn">Select all</button>
                        <span aria-hidden="true">·</span>
                        <button type="button" data-cols="none" class="xp-textbtn">Clear</button>
                    </div>
                    <?php foreach (ExportController::COLUMNS as $key => $cols):
                        $required = ExportController::REQUIRED[$key];
                        $saved    = $prefs['columns'][$key] ?? null;   // null = never chosen: all ticked
                    ?>
                    <div id="cols-<?= $key ?>" class="xp-cols-grid<?= $key === $selType ? '' : ' hidden' ?>" data-type="<?= $key ?>">
                        <?php foreach ($cols as $col => $label):
                            $isReq = in_array($col, $required, true);
                            $on    = $isReq || $saved === null || in_array($col, $saved, true);
                        ?>
                        <label class="xp-check<?= $isReq ? ' is-required' : '' ?>">
                            <input type="checkbox" name="columns[]" value="<?= $col ?>" data-label="<?= htmlspecialchars($label) ?>" <?= $on ? 'checked' : '' ?> <?= $isReq ? 'disabled data-required="1"' : '' ?>>
                            <span><?= htmlspecialchars($label) ?><?php if ($isReq): ?><small>Always included</small><?php endif; ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </details>
        </section>

        <!-- Format -->
        <fieldset class="xp-sec">
            <legend class="xp-h"><span class="xp-num" aria-hidden="true"></span>File format</legend>
            <div class="xp-formats">
                <label class="xp-format<?= $selFmt === 'excel' ? ' is-on' : '' ?>">
                    <input type="radio" name="export_format" value="excel" class="xp-radio" <?= $selFmt === 'excel' ? 'checked' : '' ?>>
                    <span class="xp-dot" aria-hidden="true"></span>
                    <span>
                        <span class="xp-format-title">Excel workbook <span class="xp-badge">Recommended</span></span>
                        <span class="xp-format-desc">.xlsx · Excel, Google Sheets and phones</span>
                    </span>
                </label>
                <label class="xp-format<?= $selFmt === 'csv' ? ' is-on' : '' ?>">
                    <input type="radio" name="export_format" value="csv" class="xp-radio" <?= $selFmt === 'csv' ? 'checked' : '' ?>>
                    <span class="xp-dot" aria-hidden="true"></span>
                    <span>
                        <span class="xp-format-title">CSV file</span>
                        <span class="xp-format-desc">.csv · plain data for other software</span>
                    </span>
                </label>
            </div>
            <p class="xp-note" id="fmtNote" data-format="excel"><?= $icon($infoIcon, 16) ?><span>Column titles stay on screen as you scroll, and every column can be sorted and filtered.</span></p>
            <p class="xp-note is-warn" id="fmtNoteCsv" data-format="csv" hidden><?= $icon('M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z', 16) ?><span>Opening a CSV straight in Excel can drop the first 0 of phone numbers and IDs. To view or print, choose Excel workbook.</span></p>
        </fieldset>
    </div>

    <!-- Your file: what the download will contain -->
    <aside class="xp-aside" aria-labelledby="sumTitle">
        <div class="card xp-sum" id="sumCard">
            <h2 class="xp-sum-title" id="sumTitle">Your file</h2>
            <div class="xp-file">
                <span class="xp-file-ext" id="sumExt">XLSX</span>
                <span class="xp-file-name" id="sumName"></span>
            </div>
            <dl class="xp-facts">
                <div><dt>Records</dt><dd id="sumRows">Counting…</dd></div>
                <div><dt>Columns</dt><dd id="sumCols">–</dd></div>
            </dl>
            <p class="xp-problem" id="sumProblem" hidden></p>
            <p class="xp-bar-text" id="barText" aria-hidden="true">Counting…</p>
            <button type="submit" id="exportBtn" class="btn btn-primary xp-btn">
                <?= $icon('M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75v-2.25M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3', 20) ?>
                <span id="exportBtnText">Download</span>
            </button>
            <p class="xp-foot">Your choices are remembered until you sign out.</p>
            <p class="xp-sr" id="sumLive" role="status" aria-live="polite"></p>
        </div>
    </aside>
</form>

<style>
/* Scoped to this page. .app-main scrolls on its own elsewhere (overflow:auto),
   which stops position:sticky; clip keeps the same clipping without that. */
.app-main { overflow: clip; }

.xp-head { margin-bottom: 1.5rem; max-width: 1120px; }
.xp-title { margin: 0; font-size: var(--text-2xl); font-weight: 800; letter-spacing: -0.03em; color: var(--clr-text); }
.xp-sub { margin: .25rem 0 0; font-size: var(--text-sm); color: var(--clr-text-muted); }

.xp-layout { max-width: 1120px; }
.xp-main { padding: 0; counter-reset: xp-step; }
.xp-main:hover, .xp-sum:hover { box-shadow: var(--shadow-sm); }   /* these cards are not clickable */
.xp-sr { position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0; }

/* Sections: one card, divided by lines; numbers follow the visible sections */
.xp-sec { margin: 0; padding: 1.5rem; border: 0; min-width: 0; counter-increment: xp-step; }
.xp-sec + .xp-sec { border-top: 1px solid var(--clr-border); }
.xp-h { display: flex; align-items: center; gap: .65rem; width: 100%; margin: 0 0 1rem; padding: 0; font-size: var(--text-base); font-weight: 700; color: var(--clr-text); }
.xp-num { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; flex-shrink: 0; border-radius: 50%; background: var(--clr-primary-50); color: var(--clr-primary-700); font-size: 13px; font-weight: 800; }
.xp-num::before { content: counter(xp-step); }
legend.xp-h { float: left; }                 /* a legend inside the section, not on its border line */
legend.xp-h + * { clear: both; }
.xp-layout [hidden] { display: none !important; }

/* Radios stay in the page (keyboard and screen readers use them) but are drawn as .xp-dot */
.xp-radio { position: absolute; opacity: 0; width: 1px; height: 1px; margin: 0; pointer-events: none; }
.xp-dot { width: 20px; height: 20px; flex-shrink: 0; border: 2px solid #94a3b8; border-radius: 50%; background: var(--clr-surface); display: inline-flex; align-items: center; justify-content: center; transition: border-color var(--dur-fast); }
.xp-dot::after { content: ''; width: 10px; height: 10px; border-radius: 50%; background: var(--clr-primary); transform: scale(0); transition: transform var(--dur-fast) var(--ease); }
.xp-radio:checked + .xp-dot { border-color: var(--clr-primary); }
.xp-radio:checked + .xp-dot::after { transform: scale(1); }
.xp-type:has(.xp-radio:focus-visible), .xp-pill:has(.xp-radio:focus-visible), .xp-format:has(.xp-radio:focus-visible) { outline: 3px solid var(--clr-primary-300); outline-offset: 2px; }

/* What: one list, scanned top to bottom */
.xp-types { display: flex; flex-direction: column; border: 1px solid var(--clr-border); border-radius: var(--radius-md); overflow: hidden; }
.xp-type { display: flex; align-items: center; gap: .9rem; min-height: 64px; padding: .75rem 1rem; cursor: pointer; background: var(--clr-surface); transition: background var(--dur-fast); }
.xp-type + .xp-type { border-top: 1px solid var(--clr-border); }
.xp-type:hover { background: var(--clr-surface-2); }
.xp-type.is-on { background: var(--clr-primary-50); }
.xp-type:has(.xp-radio:focus-visible) { outline-offset: -3px; }
.xp-type-icon { display: inline-flex; color: #64748b; flex-shrink: 0; }
.xp-type.is-on .xp-type-icon { color: var(--clr-primary); }
.xp-type-text { display: flex; flex-direction: column; min-width: 0; }
.xp-type-title { font-size: 15px; font-weight: 700; color: var(--clr-text); line-height: 1.3; }
.xp-type-desc { font-size: 13px; color: var(--clr-text-muted); line-height: 1.4; }

.xp-note { display: flex; gap: .5rem; align-items: flex-start; margin: .85rem 0 0; font-size: 13px; line-height: 1.5; color: var(--clr-text-muted); }
.xp-note svg { flex-shrink: 0; margin-top: 2px; }
.xp-note.is-warn { color: #92400e; }
.xp-note.is-warn svg { color: var(--clr-warning); }

/* Which records */
.xp-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(240px, 100%), 1fr)); gap: 1rem 1.25rem; }
.xp-field { margin: 0; padding: 0; border: 0; min-width: 0; }
.xp-label { display: block; margin: 0 0 .4rem; padding: 0; font-size: var(--text-sm); font-weight: 600; color: var(--clr-text); }
.xp-field .form-control { min-height: 44px; }
.xp-help { margin: .35rem 0 0; font-size: 12px; color: var(--clr-text-muted); }
.xp-pills { display: flex; flex-wrap: wrap; gap: .5rem; }
.xp-pill { display: inline-flex; align-items: center; gap: .55rem; min-height: 44px; padding: .5rem .95rem .5rem .75rem; border: 1px solid var(--clr-border); border-radius: var(--radius-full); cursor: pointer; font-size: var(--text-sm); font-weight: 600; color: var(--clr-text); background: var(--clr-surface); transition: border-color var(--dur-fast), background var(--dur-fast); }
.xp-pill:hover { border-color: var(--clr-primary-300); }
.xp-pill.is-on { border-color: var(--clr-primary); background: var(--clr-primary-50); }

/* Columns (closed until wanted) */
.xp-cols summary { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .5rem 1rem; min-height: 44px; padding: .6rem 1rem; border: 1px solid var(--clr-border); border-radius: var(--radius-md); cursor: pointer; list-style: none; }
.xp-cols summary::-webkit-details-marker { display: none; }
.xp-cols summary:hover { background: var(--clr-surface-2); }
.xp-cols summary:focus-visible { outline: 3px solid var(--clr-primary-300); outline-offset: 2px; }
.xp-cols[open] summary { border-radius: var(--radius-md) var(--radius-md) 0 0; background: var(--clr-surface-2); }
.xp-cols-sum { font-size: var(--text-sm); color: var(--clr-text); }
.xp-link { display: inline-flex; align-items: center; gap: .3rem; font-size: var(--text-sm); font-weight: 700; color: var(--clr-primary); }
.xp-chev { transition: transform var(--dur-fast); }
.xp-cols[open] .xp-chev { transform: rotate(180deg); }
.xp-cols-body { padding: .75rem 1rem 1rem; border: 1px solid var(--clr-border); border-top: 0; border-radius: 0 0 var(--radius-md) var(--radius-md); }
.xp-cols-actions { display: flex; align-items: center; gap: .35rem; margin-bottom: .5rem; color: var(--clr-text-muted); }
.xp-textbtn { min-height: 36px; padding: 0 .4rem; border: 0; background: none; font: inherit; font-size: var(--text-sm); font-weight: 700; color: var(--clr-primary); cursor: pointer; border-radius: 6px; }
.xp-textbtn:hover { text-decoration: underline; }
.xp-textbtn:focus-visible { outline: 3px solid var(--clr-primary-300); }
.xp-cols-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(220px, 100%), 1fr)); gap: 0 1rem; }
.xp-check { display: flex; align-items: center; gap: .7rem; min-height: 44px; padding: .35rem .4rem; border-radius: 8px; cursor: pointer; }
.xp-check:hover { background: var(--clr-surface-2); }
.xp-check input { width: 18px; height: 18px; flex-shrink: 0; margin: 0; accent-color: var(--clr-primary); cursor: pointer; }
.xp-check span { font-size: var(--text-sm); color: var(--clr-text); line-height: 1.3; }
.xp-check small { display: block; font-size: 12px; color: var(--clr-text-muted); }
.xp-check.is-required { cursor: default; }
.xp-check.is-required:hover { background: none; }

/* Format */
.xp-formats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(240px, 100%), 1fr)); gap: .75rem; }
.xp-format { display: flex; align-items: center; gap: .8rem; min-height: 64px; padding: .75rem 1rem; border: 1px solid var(--clr-border); border-radius: var(--radius-md); cursor: pointer; background: var(--clr-surface); transition: border-color var(--dur-fast), background var(--dur-fast); }
.xp-format:hover { border-color: var(--clr-primary-300); }
.xp-format.is-on { border-color: var(--clr-primary); background: var(--clr-primary-50); }
.xp-format-title { display: flex; align-items: center; flex-wrap: wrap; gap: .4rem; font-size: 15px; font-weight: 700; color: var(--clr-text); line-height: 1.3; }
.xp-format-desc { display: block; font-size: 13px; color: var(--clr-text-muted); line-height: 1.4; }
.xp-badge { padding: 1px 8px; border-radius: var(--radius-full); background: var(--clr-success-bg); color: #047857; font-size: 11px; font-weight: 700; }

/* Your file */
.xp-sum { padding: 1.25rem; }
.xp-sum-title { margin: 0 0 .9rem; font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--clr-text-muted); }
.xp-file { display: flex; align-items: center; gap: .75rem; }
.xp-file-ext { flex-shrink: 0; width: 44px; height: 52px; display: inline-flex; align-items: flex-end; justify-content: center; padding-bottom: 8px; border-radius: 6px 14px 6px 6px; background: #047857; color: #fff; font-size: 10px; font-weight: 800; letter-spacing: .04em; }
.xp-file-ext.is-csv { background: #475569; }
.xp-file-name { min-width: 0; font-size: var(--text-sm); font-weight: 600; color: var(--clr-text); line-height: 1.4; overflow-wrap: break-word; }
.xp-facts { margin: 1rem 0; padding: .75rem 0 0; border-top: 1px solid var(--clr-border); display: flex; flex-direction: column; gap: .35rem; }
.xp-facts div { display: flex; justify-content: space-between; gap: 1rem; font-size: var(--text-sm); }
.xp-facts dt { color: var(--clr-text-muted); }
.xp-facts dd { margin: 0; font-weight: 700; color: var(--clr-text); text-align: right; font-variant-numeric: tabular-nums; }
.xp-sum[aria-busy="true"] #sumRows, .xp-sum[aria-busy="true"] #sumCols, .xp-sum[aria-busy="true"] .xp-bar-text strong { color: var(--clr-text-muted); font-weight: 500; }
.xp-problem { margin: 0 0 1rem; padding: .7rem .85rem; border-radius: 10px; background: var(--clr-warning-bg); color: #92400e; font-size: 13px; line-height: 1.45; }
.xp-problem.is-error { background: var(--clr-danger-bg); color: #991b1b; }
.xp-bar-text { display: none; }
.xp-btn { width: 100%; min-height: 48px; gap: .6rem; justify-content: center; }
.xp-btn:disabled { opacity: .55; cursor: not-allowed; box-shadow: none; }
.xp-foot { margin: .75rem 0 0; font-size: 12px; color: var(--clr-text-muted); text-align: center; }

/* Wide screens: form left, file summary right and always in view */
@media (min-width: 1180px) {
    .xp-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 1.5rem; align-items: start; }
    .xp-aside { position: sticky; top: calc(var(--header-h) + 1.5rem); }
}

/* Phones and tablets: the summary becomes a bar pinned to the bottom of the screen */
@media (max-width: 1179px) {
    .xp-aside { position: sticky; bottom: 0; z-index: 20; margin: 1rem -1.5rem 0; }
    .xp-sum { display: flex; align-items: center; gap: .75rem; padding: .75rem 1.5rem calc(.75rem + env(safe-area-inset-bottom, 0px)); border-radius: 16px 16px 0 0; border-bottom: 0; box-shadow: 0 -6px 20px rgba(15, 23, 42, .08); }
    .xp-sum-title, .xp-file, .xp-facts, .xp-problem, .xp-foot { display: none; }
    .xp-bar-text { display: block; flex: 1; min-width: 0; margin: 0; font-size: var(--text-sm); color: var(--clr-text); line-height: 1.35; }
    .xp-bar-text strong { display: block; font-weight: 700; }
    .xp-bar-text span { display: block; font-size: 12px; color: var(--clr-text-muted); }
    .xp-bar-text.is-warn strong { color: #92400e; font-weight: 600; font-size: 13px; }
    .xp-btn { width: auto; flex-shrink: 0; padding-left: 1.25rem; padding-right: 1.25rem; }
}
@media (max-width: 768px) {
    .xp-aside { margin: 1rem -1rem 0; }
    .xp-sum { padding-left: 1rem; padding-right: 1rem; }
}
@media (max-width: 640px) {
    .xp-sec { padding: 1.25rem 1rem; }
    .xp-type { padding: .7rem .85rem; gap: .75rem; }
    .xp-bar-text.is-warn strong { display: -webkit-box; -webkit-line-clamp: 3; line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
}
@media (prefers-reduced-motion: reduce) {
    .xp-dot, .xp-dot::after, .xp-chev, .xp-type, .xp-pill, .xp-format { transition: none; }
}
</style>

<script>
(() => {
    const DATA = <?= json_encode($jsData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    const form = document.getElementById('exportForm');
    const $ = id => document.getElementById(id);
    const termSel = $('termSelect'), classSel = $('classSelect');
    const statusRadios = form.querySelectorAll('input[name=status]');
    const STATUS_TEXT = {
        students: ['Current students only', 'Include former students'],
        staff:    ['Active teachers only', 'Include inactive teachers'],
    };
    const TERM_TYPES = ['results', 'attendance'];
    const sum = $('sumCard'), btn = $('exportBtn'), btnText = $('exportBtnText');
    let wantedClass = DATA.classId;
    let seq = 0, waitTimer = null, request = null;
    let blocked = false;   // the server said there is nothing to download
    let busy = false;      // a download is being prepared

    const currentType = () => form.querySelector('input[name=export_type]:checked')?.value || 'students';
    const currentFmt  = () => form.querySelector('input[name=export_format]:checked')?.value === 'csv' ? 'csv' : 'excel';
    const label = () => currentFmt() === 'csv' ? 'Download CSV' : 'Download Excel';
    const show = (el, on) => el.classList.toggle('hidden', !on);
    const plural = (n, [one, many]) => n.toLocaleString() + ' ' + (n === 1 ? one : many);

    // Class list for one school year, grouped by level
    function fillClasses(yearId) {
        const keep = classSel.value !== 'all' ? +classSel.value : wantedClass;
        const keepLabel = DATA.classes.find(c => c.id === keep)?.label;
        classSel.innerHTML = '<option value="all">All classes</option>';
        let group = null, level = null, match = null;
        DATA.classes.filter(c => c.year === yearId).forEach(c => {
            if (c.level !== level) {
                level = c.level;
                group = document.createElement('optgroup');
                group.label = level;
                classSel.appendChild(group);
            }
            const o = new Option(c.label, c.id);
            group.appendChild(o);
            if (c.id === keep || (!match && c.label === keepLabel)) match = o;
        });
        // The same class in another year (BASIC 5 A → BASIC 5 A) stays selected
        classSel.value = match ? match.value : 'all';
        wantedClass = 0;
        const yearName = DATA.yearNames[yearId];
        $('classYearNote').textContent = yearName ? 'Classes in ' + yearName : '';
    }

    function apply() {
        const type = currentType(), fmt = currentFmt();

        form.querySelectorAll('.xp-type, .xp-pill, .xp-format').forEach(el =>
            el.classList.toggle('is-on', el.querySelector('input').checked));

        // Only the chosen export's column boxes are sent
        form.querySelectorAll('.xp-cols-grid').forEach(grid => {
            const on = grid.dataset.type === type;
            show(grid, on);
            grid.querySelectorAll('input:not([data-required])').forEach(cb => cb.disabled = !on);
        });

        // Filters this export uses; the section hides (and the steps renumber) when there are none
        const usesTerm = TERM_TYPES.includes(type);
        const usesClass = type === 'students' || usesTerm;
        const usesStatus = type === 'students' || type === 'staff';
        show($('filterTerm'), usesTerm);
        show($('filterClass'), usesClass);
        show($('filterStatus'), usesStatus);
        show($('secFilters'), usesTerm || usesClass || usesStatus);
        termSel.disabled = !usesTerm;
        classSel.disabled = !usesClass;
        statusRadios.forEach(r => r.disabled = !usesStatus);
        if (usesStatus) {
            [$('statusActive').textContent, $('statusAll').textContent] = STATUS_TEXT[type];
        }
        if (usesClass) {
            const term = DATA.terms.find(t => t.id === +termSel.value);
            const year = usesTerm && term ? term.year : DATA.activeYear;
            if (+classSel.dataset.year !== year) {
                fillClasses(year);
                classSel.dataset.year = year;
            }
        }

        $('typeHint').querySelector('span').textContent = DATA.hints[type] || '';
        $('fmtNote').hidden = fmt !== 'excel';
        $('fmtNoteCsv').hidden = fmt !== 'csv';
        $('sumExt').textContent = fmt === 'csv' ? 'CSV' : 'XLSX';
        $('sumExt').classList.toggle('is-csv', fmt === 'csv');
        if (!busy) btnText.textContent = label();
        columnsSummary();
    }

    // "All 8 columns are included." / "6 of 8 columns. Left out: Gender, Status."
    function columnsSummary() {
        const boxes = [...$('cols-' + currentType()).querySelectorAll('input')];
        const on = boxes.filter(b => b.checked).length;
        const off = boxes.filter(b => !b.checked).map(b => b.dataset.label);
        $('colsSummary').textContent = !off.length
            ? 'All ' + boxes.length + ' columns are included.'
            : on + ' of ' + boxes.length + ' columns. Left out: ' + (off.length <= 3 ? off.join(', ') : off.length + ' columns') + '.';
    }

    // ── Your file: ask the server what the download would contain ──
    // Phone bar: the count in bold, the details under it
    function bar(main, detail = '', warn = false) {
        const b = $('barText'), s = document.createElement('strong');
        s.textContent = main;
        b.replaceChildren(s);
        if (detail) {
            const d = document.createElement('span');
            d.textContent = detail;
            b.append(d);
        }
        b.classList.toggle('is-warn', warn);
    }

    function counting() {
        sum.setAttribute('aria-busy', 'true');
        $('sumRows').textContent = 'Counting…';
        bar('Counting…');
    }

    function render(d) {
        sum.removeAttribute('aria-busy');
        const type = currentType(), fmtWord = currentFmt() === 'csv' ? 'CSV' : 'Excel';
        const problem = $('sumProblem');
        blocked = !!(d && !d.ok);
        problem.hidden = !blocked;
        // No file name or figures for a file that will not be made
        $('sumName').parentElement.hidden = !(d && d.ok);
        sum.querySelector('.xp-facts').hidden = blocked;
        if (blocked) {
            problem.textContent = d.message;
            problem.classList.toggle('is-error', d.level === 'error');
            bar(d.message, '', true);
            $('sumLive').textContent = d.message;
        } else if (d) {
            const rows = plural(d.rows, DATA.nouns[type]);
            $('sumName').textContent = d.filename;
            $('sumRows').textContent = rows;
            $('sumCols').textContent = d.columns;
            bar(rows, d.columns + ' columns · ' + fmtWord);
            $('sumLive').textContent = 'Your file: ' + rows + ', ' + d.columns + ' columns.';
        } else {
            // Could not count (offline, signed out): the download still works and says if nothing matches
            $('sumRows').textContent = 'Not counted';
            $('sumCols').textContent = '–';
            bar(fmtWord + ' file');
        }
        if (!busy) btn.disabled = blocked;
    }

    function refresh(now = false) {
        counting();
        clearTimeout(waitTimer);
        waitTimer = setTimeout(async () => {
            const mine = ++seq;
            request?.abort();
            request = new AbortController();
            const body = new FormData(form);
            body.set('_action', 'preview');
            body.delete('download_token');
            try {
                const r = await fetch(form.action, { method: 'POST', body, signal: request.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!(r.headers.get('content-type') || '').includes('application/json')) throw new Error('not json');
                const d = await r.json();
                if (mine === seq) render(d);
            } catch (e) {
                if (e.name !== 'AbortError' && mine === seq) render(null);
            }
        }, now ? 0 : 250);
    }

    form.addEventListener('change', e => {
        if (e.target === termSel) classSel.dataset.year = '';   // the class list follows the term's year
        apply();
        refresh();
    });

    form.querySelectorAll('[data-cols]').forEach(b => b.addEventListener('click', () => {
        $('cols-' + currentType()).querySelectorAll('input:not([data-required])')
            .forEach(cb => cb.checked = b.dataset.cols === 'all');
        columnsSummary();
        refresh();
    }));

    // ── Downloading: the page stays put, so watch for the server's "started" cookie ──
    const loader = on => { if (typeof Loader !== 'undefined') on ? Loader.show() : Loader.hide(); };
    let timer = null;
    function idle() {
        busy = false;
        btn.disabled = blocked;
        btnText.textContent = label();
        loader(false);
    }
    form.addEventListener('submit', e => {
        if (blocked) { e.preventDefault(); return; }
        const token = Array.from(crypto.getRandomValues(new Uint8Array(12)), b => (b % 36).toString(36)).join('') + Date.now().toString(36);
        $('downloadToken').value = token;
        busy = true;
        loader(true);
        setTimeout(() => { btn.disabled = true; btnText.textContent = 'Preparing…'; }, 0);
        const started = Date.now();
        clearInterval(timer);
        timer = setInterval(() => {
            const done = document.cookie.split('; ').includes('export_done=' + token);
            if (done || Date.now() - started > 120000) {
                clearInterval(timer);
                document.cookie = 'export_done=; Max-Age=0; path=/';
                idle();
                if (done && typeof Toast !== 'undefined') Toast.success('Your file is downloading. Look in your Downloads folder.');
            }
        }, 400);
    });
    // Back/forward cache: never come back with a stuck button
    window.addEventListener('pageshow', e => { if (e.persisted) { idle(); refresh(true); } });

    apply();
    refresh(true);
})();
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>
