<?php
/**
 * Academic Years & Terms — the school calendar.
 *
 * One card per year with its three term slots. The current year comes first,
 * later years next, earlier years folded away. A term card opens one dialog
 * that holds everything about that term (dates, make current, delete), so the
 * page itself carries no rows of small buttons.
 */
$pageTitle = 'Academic Years & Terms';
include __DIR__ . '/../layout/header.php';

global $calendar;
$base  = defined('APP_BASE') ? APP_BASE : '';
$cal   = $calendar ?? ['current' => null, 'today' => date('Y-m-d'), 'groups' => ['now' => [], 'next' => [], 'past' => []], 'count' => 0, 'suggest' => '', 'cloneFrom' => null];
$cur   = $cal['current'];
$today = $cal['today'];
$e     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$PHASE = ['current' => 'Current', 'finished' => 'Finished', 'upcoming' => 'Upcoming', 'started' => 'Start date passed'];

// What the dialogs need, keyed by id
$jsYears = [];
$jsTerms = [];
foreach ($cal['groups'] as $list) {
    foreach ($list as $y) {
        $first = $y['terms'] ? reset($y['terms']) : null;
        $jsYears[$y['id']] = [
            'id' => (int)$y['id'], 'name' => $y['year_name'], 'current' => (bool)$y['is_current'],
            'holds' => $y['holds'], 'first' => $first['name'] ?? '', 'suggest' => $y['suggest'],
        ];
        foreach ($y['terms'] as $t) {
            $jsTerms[$t['id']] = [
                'id' => (int)$t['id'], 'year' => (int)$t['academic_year_id'], 'yearName' => $t['year_name'],
                'n' => (int)$t['term_number'], 'name' => $t['name'],
                'start' => $t['start_date'] ?? '', 'end' => $t['end_date'] ?? '', 'next' => $t['next_term_begins'] ?? '',
                'days' => (int)$t['total_school_days'], 'current' => (bool)$t['is_active'], 'holds' => $t['holds'],
            ];
        }
    }
}
$json = fn($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$icon = function (string $name, int $size = 16): string {
    $paths = [
        'plus'   => 'M12 5v14M5 12h14',
        'edit'   => 'M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z',
        'arrow'  => 'M14 5l7 7m0 0l-7 7m7-7H3',
        'cal'    => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
        'chev'   => 'M19 9l-7 7-7-7',
        'warn'   => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z',
    ];
    return '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="' . $size . '" height="' . $size . '" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . $paths[$name] . '"/></svg>';
};

/** One year card with its three term slots. $label: "Current year", "Next year" or none. */
$renderYear = function (array $y, string $label = '') use ($e, $icon, $PHASE): void {
    $id = (int)$y['id'];
    ?>
    <section class="card ay-year<?= $y['is_current'] ? ' is-current' : '' ?>" id="year-<?= $id ?>" aria-labelledby="year-<?= $id ?>-name">
      <header class="ay-year-head">
        <div class="ay-year-name">
          <h2 id="year-<?= $id ?>-name"><?= $e($y['year_name']) ?></h2>
          <?php if ($label !== ''): ?><span class="ay-chip <?= $y['is_current'] ? 'is-year' : 'is-next' ?>"><?= $e($label) ?></span><?php endif; ?>
        </div>
        <button type="button" class="btn btn-ghost btn-sm ay-year-edit" data-edit-year="<?= $id ?>" aria-label="Edit <?= $e($y['year_name']) ?>">
          <?= $icon('edit', 15) ?><span>Edit year</span>
        </button>
      </header>
      <ol class="ay-terms" aria-label="Terms in <?= $e($y['year_name']) ?>">
        <?php for ($n = 1; $n <= 3; $n++): $t = $y['terms'][$n] ?? null; ?>
        <li>
          <?php if ($t):
              $custom = strcasecmp(trim($t['name']), "Term {$n}") !== 0; ?>
          <button type="button" class="ay-term is-<?= $t['phase'] ?>" data-edit-term="<?= (int)$t['id'] ?>">
            <span class="ay-term-top">
              <span class="ay-term-name"><?= $e($t['name']) ?><?php if ($custom): ?> <small>Term <?= $n ?></small><?php endif; ?></span>
              <span class="ay-chip is-<?= $t['phase'] ?>"><?= $PHASE[$t['phase']] ?></span>
            </span>
            <?php if ($t['range'] !== ''): ?>
              <span class="ay-term-dates"><?= $e($t['range']) ?></span>
            <?php else: ?>
              <span class="ay-term-dates is-missing">No dates yet</span>
            <?php endif; ?>
            <span class="ay-term-meta">
              <?= (int)$t['total_school_days'] ?> school days<?php if (!empty($t['next_term_begins'])): ?> · Next term <?= $e(SchoolCalendar::date($t['next_term_begins'])) ?><?php endif; ?>
            </span>
            <span class="ay-term-edit"><?= $icon('edit', 14) ?><span>Edit</span></span>
          </button>
          <?php else:
              // The term before it already says when this one begins
              $begins = $y['suggest'][$n]['start'] ?? ''; ?>
          <button type="button" class="ay-add" data-add-term="<?= $id ?>" data-n="<?= $n ?>">
            <span class="ay-add-icon"><?= $icon('plus', 16) ?></span>
            <span class="ay-add-text">Add Term <?= $n ?><?php if ($begins !== ''): ?><small>Begins <?= $e(SchoolCalendar::date($begins)) ?></small><?php endif; ?></span>
          </button>
          <?php endif; ?>
        </li>
        <?php endfor; ?>
      </ol>
    </section>
    <?php
};
?>

<div class="ay-wrap">
  <div class="ay-head">
    <div>
      <h1 class="ay-title">Academic Years &amp; Terms</h1>
      <p class="ay-sub">Set up each year's terms and dates. The current term is where teachers enter scores and which report cards print.</p>
    </div>
    <?php if ($cal['count'] > 0): ?>
    <button type="button" class="btn btn-outline ay-new" data-new-year>
      <?= $icon('plus') ?> New academic year
    </button>
    <?php endif; ?>
  </div>

  <?php if ($cal['count'] === 0): ?>
  <!-- First run -->
  <div class="card ay-empty">
    <span class="ay-empty-icon"><?= $icon('cal', 40) ?></span>
    <h2>No academic years yet</h2>
    <p>Create the first year, like <?= $e($cal['suggest']) ?>, with its three terms. You can add the dates afterwards.</p>
    <button type="button" class="btn btn-primary ay-empty-btn" data-new-year><?= $icon('plus') ?> Create academic year</button>
  </div>

  <?php else: ?>

  <?php if ($cur):
      $isLast = (int)$cur['term_number'] >= 3;
      $range  = SchoolCalendar::range($cur['start_date'], $cur['end_date']);
      $prog   = SchoolCalendar::progress($cur, $today);
      $notYet = !empty($cur['start_date']) && $cur['start_date'] > $today;
      $ended  = !empty($cur['end_date']) && $cur['end_date'] < $today;
      $soon   = !empty($cur['end_date']) && !$ended && SchoolCalendar::daysBetween($today, $cur['end_date']) <= 14;
      $when   = match (true) {
          $notYet => 'Starts ' . SchoolCalendar::relative($cur['start_date'], $today),
          $ended  => 'Ended ' . SchoolCalendar::relative($cur['end_date'], $today),
          !empty($cur['end_date']) => 'Ends ' . SchoolCalendar::relative($cur['end_date'], $today),
          default => '',
      };
      // Amber once the end is near or has passed: that is when the next step is due
      $tone = match (true) { $notYet => 'info', $ended || $soon => 'soon', default => 'ok' };
  ?>
  <section class="card ay-now" aria-labelledby="nowTitle">
    <div class="ay-now-main">
      <p class="ay-eyebrow"><span class="ay-live" aria-hidden="true"></span>Current term</p>
      <h2 class="ay-now-title" id="nowTitle"><?= $e($cur['name']) ?> · <?= $e($cur['year_name']) ?></h2>
      <p class="ay-now-meta">
        <?php if ($range !== ''): ?>
          <span><?= $e($range) ?></span>
          <?php if ($when): ?><span class="ay-pill is-<?= $tone ?>"><?= $e($when) ?></span><?php endif; ?>
        <?php else: ?>
          <span>No dates yet</span>
          <button type="button" class="ay-inline" data-edit-term="<?= (int)$cur['id'] ?>">Add dates</button>
        <?php endif; ?>
      </p>
      <?php if ($prog !== null && !$notYet): ?>
      <div class="ay-bar" role="progressbar" aria-label="How far into the term" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $prog ?>" aria-valuetext="<?= $prog ?>% of the term has passed"><span style="width:<?= $prog ?>%"></span></div>
      <?php endif; ?>
    </div>
    <a class="btn <?= ($ended || $soon) ? 'btn-primary' : 'btn-outline' ?> ay-now-cta" href="<?= $base ?>/admin/transition?task=<?= $isLast ? 'year' : 'term' ?>">
      <?= $isLast ? 'Start the new academic year' : 'Start the next term' ?> <?= $icon('arrow') ?>
    </a>
  </section>
  <?php else: ?>
  <section class="card ay-now is-none" role="status">
    <span class="ay-now-warn"><?= $icon('warn', 22) ?></span>
    <div class="ay-now-main">
      <h2 class="ay-now-title">No current term</h2>
      <p class="ay-now-text">Teachers can't enter scores until a term is current. Open a term below and choose <strong>Make current</strong>.</p>
    </div>
  </section>
  <?php endif; ?>

  <?php foreach ($cal['groups']['now'] as $y) $renderYear($y, 'Current year'); ?>
  <?php foreach ($cal['groups']['next'] as $i => $y) $renderYear($y, $cur && $i === 0 ? 'Next year' : ''); ?>

  <!-- Phones: the header button is hidden and a new year is added here, after the last year -->
  <button type="button" class="ay-add ay-add-year" data-new-year>
    <span class="ay-add-icon"><?= $icon('plus', 16) ?></span>
    <span class="ay-add-text">New academic year<small>Next: <?= $e($cal['suggest']) ?></small></span>
  </button>

  <?php if ($cal['groups']['past']): ?>
  <details class="ay-past">
    <summary><?= $icon('chev', 16) ?> Earlier years <span>(<?= count($cal['groups']['past']) ?>)</span></summary>
    <div class="ay-past-body">
      <?php foreach ($cal['groups']['past'] as $y) $renderYear($y); ?>
    </div>
  </details>
  <?php endif; ?>

  <?php endif; ?>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

<!-- Dialogs sit outside the page content: .app-main keeps a transform from its
     fade-in, which would pin position:fixed dialogs to it instead of the screen
     (on phones the Save button ended up below the bottom edge). -->

<!-- ══ Year dialog ══════════════════════════════════════════════ -->
<div id="modal-year" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="year-title" style="display:none;">
  <div class="modal w-full max-w-md mx-4">
    <div class="modal-header">
      <h3 class="modal-title" id="year-title">New academic year</h3>
      <button type="button" class="modal-close" data-close aria-label="Close">&times;</button>
    </div>
    <form method="POST" action="<?= $base ?>/admin/years" id="form-year" novalidate>
      <?= CSRF::field() ?>
      <input type="hidden" name="_action" value="year_store">
      <input type="hidden" name="year_id" id="year-id" value="">
      <input type="hidden" name="return" value="">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label" for="year-name">Year</label>
          <input type="text" id="year-name" name="year_name" class="form-control ay-input" maxlength="9"
                 placeholder="<?= $e($cal['suggest']) ?>" autocomplete="off" inputmode="numeric" aria-describedby="year-name-help year-name-err">
          <p class="ay-hint" id="year-name-help">Two years in a row, like <?= $e($cal['suggest']) ?>.</p>
          <p class="ay-err" id="year-name-err" role="alert"></p>
        </div>

        <div id="year-new-only">
          <label class="ay-check">
            <input type="checkbox" name="add_terms" value="1" checked>
            <span>Add Term 1, Term 2 and Term 3<small>You can add their dates afterwards.</small></span>
          </label>
          <?php if (!empty($cal['cloneFrom']['classes'])): ?>
          <label class="ay-check">
            <input type="checkbox" name="clone_classes" value="1" checked>
            <span>Copy the <?= SchoolCalendar::plural($cal['cloneFrom']['classes'], 'class', 'classes') ?> from <?= $e($cal['cloneFrom']['name']) ?><small>With their form teachers, so Promotions can place students straight into them.</small></span>
          </label>
          <?php endif; ?>
        </div>

        <div class="ay-more" id="year-more" hidden>
          <div class="ay-more-row" id="year-make-row">
            <p><strong>Make this the current year</strong><span id="year-make-text"></span></p>
            <button type="button" class="btn btn-outline btn-sm" id="year-make">Make current</button>
          </div>
          <div class="ay-more-row">
            <p><strong>Delete this year</strong><span id="year-del-text"></span></p>
            <button type="button" class="btn btn-outline btn-danger btn-sm" id="year-del">Delete</button>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-cancel>Cancel</button>
        <button type="submit" class="btn btn-primary" id="year-save">Create year</button>
      </div>
    </form>
  </div>
</div>

<!-- ══ Term dialog ══════════════════════════════════════════════ -->
<div id="modal-term" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="term-title" style="display:none;">
  <div class="modal w-full max-w-lg mx-4">
    <div class="modal-header">
      <h3 class="modal-title" id="term-title">Add term</h3>
      <button type="button" class="modal-close" data-close aria-label="Close">&times;</button>
    </div>
    <form method="POST" action="<?= $base ?>/admin/years" id="form-term" novalidate>
      <?= CSRF::field() ?>
      <input type="hidden" name="_action" value="term_store">
      <input type="hidden" name="term_id" id="term-id" value="">
      <input type="hidden" name="academic_year_id" id="term-year" value="">
      <input type="hidden" name="term_number" id="term-n" value="">
      <input type="hidden" name="return" value="">
      <div class="modal-body">
        <p class="ay-current-note" id="term-current-note" hidden><span class="ay-live" aria-hidden="true"></span>This is the current term.</p>

        <div class="form-group">
          <label class="form-label" for="term-name">Name on report cards</label>
          <input type="text" id="term-name" name="name" class="form-control ay-input" maxlength="50" autocomplete="off" aria-describedby="term-name-err">
          <p class="ay-err" id="term-name-err" role="alert"></p>
        </div>

        <div class="ay-row">
          <div class="form-group">
            <label class="form-label" for="term-start">Starts</label>
            <input type="date" id="term-start" name="start_date" class="form-control ay-input" aria-describedby="term-start-err">
            <p class="ay-err" id="term-start-err" role="alert"></p>
          </div>
          <div class="form-group">
            <label class="form-label" for="term-end">Ends</label>
            <input type="date" id="term-end" name="end_date" class="form-control ay-input" aria-describedby="term-end-help term-end-err">
            <p class="ay-hint" id="term-end-help">Vacation date on report cards.</p>
            <p class="ay-err" id="term-end-err" role="alert"></p>
          </div>
        </div>

        <div class="ay-row">
          <div class="form-group">
            <label class="form-label" for="term-days">School days</label>
            <input type="number" id="term-days" name="total_school_days" class="form-control ay-input" min="1" max="366" inputmode="numeric" aria-describedby="term-days-help term-days-err">
            <p class="ay-hint" id="term-days-help">Attendance is out of this number.</p>
            <p class="ay-hint" id="term-days-suggest" hidden></p>
            <p class="ay-err" id="term-days-err" role="alert"></p>
          </div>
          <div class="form-group">
            <label class="form-label" for="term-next">Next term begins</label>
            <input type="date" id="term-next" name="next_term_begins" class="form-control ay-input" aria-describedby="term-next-help term-next-err">
            <p class="ay-hint" id="term-next-help">Printed on report cards.</p>
            <p class="ay-err" id="term-next-err" role="alert"></p>
          </div>
        </div>

        <div class="ay-more" id="term-more" hidden>
          <div class="ay-more-row" id="term-make-row">
            <p><strong>Make this the current term</strong><span>Score entry, report cards and the dashboard switch to it.</span></p>
            <button type="button" class="btn btn-outline btn-sm" id="term-make">Make current</button>
          </div>
          <div class="ay-more-row">
            <p><strong>Delete this term</strong><span id="term-del-text"></span></p>
            <button type="button" class="btn btn-outline btn-danger btn-sm" id="term-del">Delete</button>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-cancel>Cancel</button>
        <button type="submit" class="btn btn-primary" id="term-save">Save term</button>
      </div>
    </form>
  </div>
</div>

<!-- Make current / delete -->
<form method="POST" action="<?= $base ?>/admin/years" id="form-act" hidden>
  <?= CSRF::field() ?>
  <input type="hidden" name="_action" value="">
  <input type="hidden" name="year_id" value="">
  <input type="hidden" name="term_id" value="">
  <input type="hidden" name="return" value="">
</form>

<style>
/* ── Page background ─────────────────────────────────────────────
   A soft wash of the school purple across the top that fades into the
   usual page colour, over a faint dot grid. Decorative only: cards stay
   white, and text that sits on the background uses a darker grey. */
.app-content:has(.ay-wrap) {
    background-color: var(--clr-bg);
    background-image:
        radial-gradient(ellipse 65% 360px at 0 0, rgba(150, 51, 204, .15), rgba(150, 51, 204, 0) 70%),
        radial-gradient(ellipse 55% 320px at 100% 0, rgba(79, 70, 229, .10), rgba(79, 70, 229, 0) 70%),
        linear-gradient(to bottom, rgba(252, 250, 255, 0) 120px, var(--clr-bg) 520px),
        radial-gradient(circle, rgba(102, 35, 145, .14) 1px, rgba(102, 35, 145, 0) 1.5px);
    background-size: 100% 100%, 100% 100%, 100% 100%, 22px 22px;
    background-repeat: no-repeat, no-repeat, no-repeat, repeat;
}
@media (prefers-contrast: more) {
    .app-content:has(.ay-wrap) { background-image: none; }
}

.ay-wrap { max-width: 1120px; }
.ay-wrap [hidden], .modal [hidden] { display: none !important; }

/* ── Heading ── */
.ay-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 1rem; margin-bottom: 1.5rem; }
.ay-title { margin: 0; font-size: var(--text-2xl); font-weight: 800; line-height: 1.2; letter-spacing: -0.03em; color: var(--clr-text); }
.ay-sub { margin: .35rem 0 0; max-width: 62ch; font-size: var(--text-sm); color: #475569; }
.ay-new { min-height: 44px; background: rgba(255, 255, 255, .85); }

/* Cards here are not clickable as a whole: no hover lift */
.ay-year:hover, .ay-empty:hover { box-shadow: var(--shadow-sm); }

/* ── Current term ── */
.ay-now, .ay-now:hover {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem 1.5rem;
    padding: 1.25rem 1.5rem; margin-bottom: 1.5rem;
    border-color: #bbf0d6;
    background: linear-gradient(115deg, #ecfdf5 0%, #ffffff 55%);
    box-shadow: 0 1px 2px rgba(15, 23, 42, .04), 0 12px 28px -18px rgba(5, 150, 105, .5);
}
.ay-now-main { flex: 1 1 320px; min-width: 0; }
.ay-eyebrow { display: flex; align-items: center; gap: .5rem; margin: 0 0 .25rem; font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #047857; }
.ay-live { display: inline-block; width: 8px; height: 8px; flex-shrink: 0; border-radius: 50%; background: var(--clr-success); box-shadow: 0 0 0 3px rgba(16, 185, 129, .2); }
.ay-now-title { margin: 0; font-size: 1.375rem; font-weight: 800; line-height: 1.25; letter-spacing: -.015em; color: var(--clr-text); }
.ay-now-meta { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem .6rem; margin: .45rem 0 0; font-size: var(--text-sm); font-weight: 500; color: #334155; font-variant-numeric: tabular-nums; }
.ay-now-text { margin: .2rem 0 0; font-size: var(--text-sm); color: #475569; }
.ay-pill { display: inline-flex; align-items: center; padding: 1px 10px; border-radius: 99px; font-size: 12px; font-weight: 700; line-height: 1.7; white-space: nowrap; }
.ay-pill.is-ok   { background: #d1fae5; color: #065f46; }
.ay-pill.is-soon { background: #fef3c7; color: #92400e; }
.ay-pill.is-info { background: var(--clr-info-bg); color: #1d4ed8; }
.ay-bar { height: 8px; max-width: 460px; margin-top: .85rem; border-radius: 99px; background: rgba(15, 23, 42, .08); overflow: hidden; }
.ay-bar span { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #34d399, #059669); }
.ay-now-cta { min-height: 44px; }
.ay-now.is-none, .ay-now.is-none:hover { align-items: flex-start; flex-wrap: nowrap; border-color: #fcd34d; background: linear-gradient(115deg, #fffbeb 0%, #ffffff 60%); box-shadow: var(--shadow-sm); }
.ay-now-warn { color: #d97706; flex-shrink: 0; margin-top: 2px; }
.ay-inline { padding: 0; border: 0; background: none; font: inherit; font-weight: 700; color: var(--clr-primary); cursor: pointer; text-decoration: underline; }

/* ── Years ── */
.ay-year { container: ay-year / inline-size; padding: 0; margin-bottom: 1.25rem; overflow: hidden; }
.ay-year.is-current { border-color: var(--clr-primary-200); }
.ay-year-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .85rem 1rem .85rem 1.25rem; border-bottom: 1px solid var(--clr-border); }
.ay-year.is-current .ay-year-head { background: linear-gradient(90deg, var(--clr-primary-50), #ffffff); }
.ay-year-name { display: flex; align-items: center; flex-wrap: wrap; gap: .4rem .75rem; min-width: 0; }
.ay-year-name h2 { margin: 0; font-size: 1.125rem; font-weight: 800; letter-spacing: -.01em; color: var(--clr-text); font-variant-numeric: tabular-nums; }
.ay-year-edit { min-height: 40px; flex-shrink: 0; }
.ay-terms { list-style: none; margin: 0; padding: 1rem 1.25rem 1.25rem; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; }
.ay-terms > li { min-width: 0; }

/* A term */
.ay-term { position: relative; width: 100%; height: 100%; min-height: 118px; display: flex; flex-direction: column; align-items: stretch; gap: .3rem; padding: .85rem 1rem; text-align: left; border: 1px solid var(--clr-border); border-radius: var(--radius-md); background: var(--clr-surface); font: inherit; color: inherit; cursor: pointer; transition: border-color var(--dur-fast), box-shadow var(--dur-fast), transform var(--dur-fast); }
.ay-term:hover { border-color: var(--clr-primary-300); box-shadow: 0 8px 18px -10px rgba(102, 35, 145, .35); transform: translateY(-1px); }
.ay-term:active { transform: none; }
.ay-term:focus-visible, .ay-add:focus-visible, .ay-inline:focus-visible, .ay-past summary:focus-visible { outline: 3px solid var(--clr-primary-300); outline-offset: 2px; }
.ay-term.is-current { border-color: #6ee7b7; background: #f3fdf9; box-shadow: inset 3px 0 0 var(--clr-success); }
.ay-term.is-current:hover { box-shadow: inset 3px 0 0 var(--clr-success), 0 8px 18px -10px rgba(5, 150, 105, .4); }
.ay-term.is-finished .ay-term-name, .ay-term.is-finished .ay-term-dates { color: var(--clr-text-muted); }
.ay-term-top { display: flex; align-items: flex-start; justify-content: space-between; gap: .5rem; }
.ay-term-name { font-size: 15px; font-weight: 700; color: var(--clr-text); line-height: 1.3; overflow-wrap: anywhere; }
.ay-term-name small { display: block; font-size: 12px; font-weight: 500; color: var(--clr-text-muted); }
.ay-term-dates { font-size: var(--text-sm); font-weight: 600; color: var(--clr-text); font-variant-numeric: tabular-nums; }
.ay-term-dates.is-missing { font-weight: 600; color: #b45309; }
.ay-term-meta { font-size: 12px; color: var(--clr-text-muted); line-height: 1.45; }
.ay-term-edit { display: inline-flex; align-items: center; gap: .3rem; margin-top: auto; padding-top: .35rem; font-size: 12px; font-weight: 700; color: var(--clr-primary); }

/* An empty slot, and the new-year button on phones */
.ay-add { width: 100%; height: 100%; min-height: 118px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .45rem; padding: .75rem; border: 1.5px dashed #cbd5e1; border-radius: var(--radius-md); background: rgba(248, 250, 252, .7); font: inherit; color: #475569; text-align: center; cursor: pointer; transition: border-color var(--dur-fast), color var(--dur-fast), background var(--dur-fast); }
.ay-add:hover { border-color: var(--clr-primary-300); color: var(--clr-primary-700); background: var(--clr-primary-50); }
.ay-add-icon { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; flex-shrink: 0; border: 1px solid var(--clr-border); border-radius: 50%; background: #fff; color: var(--clr-primary); }
.ay-add:hover .ay-add-icon { border-color: var(--clr-primary-200); }
.ay-add-text { font-size: var(--text-sm); font-weight: 700; line-height: 1.3; }
.ay-add-text small { display: block; margin-top: 2px; font-size: 12px; font-weight: 500; color: var(--clr-text-muted); }
.ay-add-year { display: none; }

.ay-chip { display: inline-flex; align-items: center; gap: .35rem; padding: 2px 9px; border-radius: 99px; font-size: 11px; font-weight: 700; line-height: 1.6; white-space: nowrap; background: #f1f5f9; color: #475569; }
.ay-chip.is-current { background: var(--clr-success-bg); color: #047857; }
.ay-chip.is-current::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: var(--clr-success); }
.ay-chip.is-upcoming, .ay-chip.is-next { background: var(--clr-info-bg); color: #1d4ed8; }
.ay-chip.is-started { background: var(--clr-warning-bg); color: #b45309; }
.ay-chip.is-year { background: var(--clr-primary-100); color: var(--clr-primary-700); }

/* A narrow year card (phones, and tablets with the menu open): terms become a list */
@container ay-year (max-width: 640px) {
    .ay-terms { grid-template-columns: 1fr; gap: .5rem; padding: .75rem; }
    .ay-term { min-height: 0; gap: .2rem; padding: .8rem 3.5rem .85rem 1rem; }
    .ay-term-edit { position: absolute; top: 50%; right: .75rem; width: 36px; height: 36px; margin: -18px 0 0; padding: 0; justify-content: center; border-radius: 50%; background: var(--clr-primary-50); }
    .ay-term-edit span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    .ay-add { min-height: 56px; flex-direction: row; justify-content: flex-start; gap: .75rem; padding: .6rem 1rem; text-align: left; }
}
@supports not (container-type: inline-size) {
    @media (max-width: 640px) { .ay-terms { grid-template-columns: 1fr; } .ay-term, .ay-add { min-height: 0; } }
}

/* ── Earlier years ── */
.ay-past { margin-top: .5rem; }
.ay-past summary { display: inline-flex; align-items: center; gap: .5rem; min-height: 44px; padding: 0 .75rem; margin-left: -.75rem; border-radius: var(--radius-md); font-size: var(--text-sm); font-weight: 700; color: #475569; cursor: pointer; list-style: none; }
.ay-past summary::-webkit-details-marker { display: none; }
.ay-past summary:hover { color: var(--clr-text); background: rgba(255, 255, 255, .7); }
.ay-past summary span { font-weight: 500; }
.ay-past summary svg { transform: rotate(-90deg); transition: transform var(--dur-fast); }
.ay-past[open] summary svg { transform: none; }
.ay-past-body { margin-top: .75rem; }

/* ── First run ── */
.ay-empty { padding: 3.5rem 1.5rem; text-align: center; border-style: dashed; }
.ay-empty-icon { display: inline-flex; padding: 1.1rem; margin-bottom: 1rem; border-radius: 50%; background: var(--clr-primary-50); color: var(--clr-primary); }
.ay-empty h2 { margin: 0 0 .4rem; font-size: 1.25rem; font-weight: 800; color: var(--clr-text); }
.ay-empty p { max-width: 42ch; margin: 0 auto 1.5rem; font-size: var(--text-sm); color: var(--clr-text-muted); }
.ay-empty-btn { min-height: 44px; }

/* ── Dialogs ── */
.ay-input { min-height: 44px; }
.ay-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 1rem; }
.ay-hint { margin: .35rem 0 0; font-size: 12px; color: var(--clr-text-muted); line-height: 1.45; }
.ay-hint button { padding: 0; border: 0; background: none; font: inherit; font-weight: 700; color: var(--clr-primary); cursor: pointer; text-decoration: underline; }
.ay-err { margin: .35rem 0 0; font-size: 12px; font-weight: 600; color: #b91c1c; }
.ay-err:empty { display: none; }
.ay-input[aria-invalid="true"] { border-color: var(--clr-danger); box-shadow: 0 0 0 3px rgba(239, 68, 68, .12); }
.ay-check { display: flex; align-items: flex-start; gap: .7rem; padding: .7rem .8rem; margin-top: .5rem; border-radius: var(--radius-md); background: var(--clr-surface-2); cursor: pointer; }
.ay-check input { width: 18px; height: 18px; margin: 2px 0 0; flex-shrink: 0; accent-color: var(--clr-primary); cursor: pointer; }
.ay-check span { font-size: var(--text-sm); font-weight: 600; color: var(--clr-text); line-height: 1.35; }
.ay-check small { display: block; margin-top: 2px; font-size: 12px; font-weight: 400; color: var(--clr-text-muted); }
.ay-current-note { display: flex; align-items: center; gap: .55rem; margin: 0 0 1rem; padding: .6rem .8rem; border-radius: var(--radius-md); background: var(--clr-success-bg); font-size: 13px; font-weight: 600; color: #047857; }
.ay-more { display: flex; flex-direction: column; gap: .9rem; margin-top: .5rem; padding-top: 1rem; border-top: 1px solid var(--clr-border); }
.ay-more-row { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
.ay-more-row p { margin: 0; min-width: 0; }
.ay-more-row strong { display: block; font-size: var(--text-sm); color: var(--clr-text); }
.ay-more-row span { display: block; font-size: 12px; color: var(--clr-text-muted); line-height: 1.45; }
.ay-more-row .btn { flex-shrink: 0; min-height: 40px; }
.ay-more-row .btn:disabled { opacity: .5; cursor: not-allowed; }
#modal-year .modal-footer .btn, #modal-term .modal-footer .btn { min-height: 44px; }

@media (max-width: 768px) {
    .ay-now, .ay-now:hover { padding: 1rem 1.1rem; }
    .ay-now-cta { width: 100%; justify-content: center; }
}
@media (max-width: 640px) {
    .ay-head { margin-bottom: 1.1rem; }
    .ay-title { font-size: 1.5rem; }
    .ay-now-title { font-size: 1.25rem; }
    /* Adding a year is a once-a-year job: on phones it waits at the end of the list */
    .ay-new { display: none; }
    .ay-add-year { display: flex; flex-direction: row; justify-content: flex-start; gap: .75rem; height: auto; min-height: 64px; margin: 0 0 1.25rem; padding: .75rem 1rem; text-align: left; background: rgba(255, 255, 255, .75); }
    .ay-year-head { padding: .7rem .75rem .7rem 1rem; }
    .ay-year-edit span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    .ay-year-edit { min-width: 44px; min-height: 44px; justify-content: center; padding: 0; }
}
@media (max-width: 480px) {
    .ay-row { grid-template-columns: 1fr; }
    .ay-more-row { flex-direction: column; align-items: stretch; gap: .5rem; }
    .ay-more-row .btn { justify-content: center; }
}
@media (prefers-reduced-motion: reduce) {
    .ay-term, .ay-add, .ay-past summary svg { transition: none; }
    .ay-term:hover { transform: none; }
}
</style>

<script>
// Runs once app.js (loaded by the footer) has defined openModal, confirmAction and Loader
document.addEventListener('DOMContentLoaded', () => {
  const YEARS = <?= $json((object)$jsYears) ?>;
  const TERMS = <?= $json((object)$jsTerms) ?>;
  const BASE  = <?= $json($base) ?>;
  const CUR   = <?= $json($cur ? ['id' => (int)$cur['id'], 'year' => (int)$cur['academic_year_id'], 'n' => (int)$cur['term_number']] : null) ?>;
  const params = new URLSearchParams(location.search);
  const RETURN = ['term', 'year'].includes(params.get('return')) ? params.get('return') : '';
  const $ = id => document.getElementById(id);
  let ret = '';   // set only for the dialog opened from Session Transition

  const fmt = d => d ? new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '';
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function weekdays(a, b) {
    if (!a || !b || b < a) return 0;
    let n = 0;
    for (let d = new Date(a + 'T00:00:00'), end = new Date(b + 'T00:00:00'); d <= end; d.setDate(d.getDate() + 1)) {
      const w = d.getDay(); if (w > 0 && w < 6) n++;
    }
    return n;
  }

  // ── Field errors (shown under the field, read out by screen readers) ──
  function setErr(input, msg) {
    const box = $(input.id + '-err');
    input.setAttribute('aria-invalid', msg ? 'true' : 'false');
    if (box) box.textContent = msg || '';
    return !msg;
  }
  function clearErrs(form) { form.querySelectorAll('.ay-input').forEach(i => setErr(i, '')); }

  function open(id, r) {
    ret = r || '';
    document.querySelectorAll('#modal-year [name=return], #modal-term [name=return]').forEach(i => i.value = ret);
    openModal(id);
  }
  function cancel(id) {
    if (ret) { location.href = BASE + '/admin/transition?task=' + ret; return; }
    closeModal(id);
  }
  document.querySelectorAll('[data-cancel], [data-close]').forEach(b => b.addEventListener('click', () => cancel(b.closest('.modal-backdrop').id)));

  // ── Years ──────────────────────────────────────────────────────
  const yForm = $('form-year'), yName = $('year-name');

  function newYear(name, r) {
    yForm.reset(); clearErrs(yForm);
    $('year-id').value = '';
    yName.value = name || <?= $json($cal['suggest']) ?>;
    $('year-title').textContent = 'New academic year';
    $('year-save').textContent = 'Create year';
    $('year-new-only').hidden = false;
    $('year-more').hidden = true;
    open('modal-year', r);
  }

  function editYear(id) {
    const y = YEARS[id]; if (!y) return;
    yForm.reset(); clearErrs(yForm);
    $('year-id').value = y.id;
    yName.value = y.name;
    $('year-title').textContent = 'Edit ' + y.name;
    $('year-save').textContent = 'Save';
    $('year-new-only').hidden = true;
    $('year-more').hidden = false;

    $('year-make-row').hidden = y.current;
    const make = $('year-make');
    make.disabled = !y.first;
    $('year-make-text').textContent = y.first
      ? 'Everyone moves to its first term, ' + y.first + '.'
      : 'Add a term to this year first.';
    make.onclick = () => confirmAction({
      title: 'Make ' + y.name + ' current?',
      message: 'Score entry, report cards and the dashboard switch to <b>' + esc(y.first + ' · ' + y.name) + '</b> for everyone. Nothing is copied or deleted.'
        + (CUR ? '<br><br>Closing the year? Use <a href="' + BASE + '/admin/transition?task=year" style="color:var(--clr-primary);font-weight:700;text-decoration:underline">Start the new academic year</a> instead. It carries classes, teachers and students across.' : ''),
      type: 'warning', confirmText: 'Make current'
    }, () => act('year_activate', { year_id: y.id }));

    const del = $('year-del');
    const why = y.current ? "It's the current year." : (y.holds ? 'It has ' + y.holds + '.' : '');
    del.disabled = !!why;
    $('year-del-text').textContent = why ? "Can't delete: " + why.charAt(0).toLowerCase() + why.slice(1) : 'Its empty terms are deleted with it.';
    del.onclick = () => confirmAction({
      title: 'Delete ' + y.name + '?',
      message: 'The year and its empty terms are removed. This can\'t be undone.',
      type: 'danger', confirmText: 'Delete year'
    }, () => act('year_delete', { year_id: y.id }));

    open('modal-year', '');
  }

  function checkYear() {
    const v = yName.value.trim(), m = v.match(/^(\d{4})\/(\d{4})$/);
    if (!v) return setErr(yName, 'Enter the year.');
    if (!m) return setErr(yName, 'Write it as two years with a slash, like ' + <?= $json($cal['suggest']) ?> + '.');
    if (+m[2] !== +m[1] + 1) return setErr(yName, 'The second year should be ' + (+m[1] + 1) + '.');
    return setErr(yName, '');
  }
  // Phone number pads have no slash: "2027" becomes "2027/2028", "20272028" becomes "2027/2028"
  function tidyYear() {
    const d = yName.value.replace(/\D/g, '');
    if (d.length === 4) yName.value = d + '/' + (+d + 1);
    else if (d.length === 8) yName.value = d.slice(0, 4) + '/' + d.slice(4);
  }
  yName.addEventListener('blur', () => { tidyYear(); if (yName.value) checkYear(); });
  yName.addEventListener('input', () => { if (yName.getAttribute('aria-invalid') === 'true') checkYear(); });
  yForm.addEventListener('submit', ev => {
    tidyYear();
    if (!checkYear()) { ev.preventDefault(); yName.focus(); return; }
    $('year-save').disabled = true; Loader.show();
  });

  // ── Terms ──────────────────────────────────────────────────────
  const tForm = $('form-term');
  const f = { name: $('term-name'), start: $('term-start'), end: $('term-end'), days: $('term-days'), next: $('term-next') };

  function fillTerm(t) {
    tForm.reset(); clearErrs(tForm);
    $('term-id').value = t.id || '';
    $('term-year').value = t.year;
    $('term-n').value = t.n;
    f.name.value = t.name; f.start.value = t.start || ''; f.end.value = t.end || '';
    f.days.value = t.days || 60; f.next.value = t.next || '';
    suggestDays();
  }

  function addTerm(yearId, n, r) {
    const y = YEARS[yearId]; if (!y) return;
    const s = (y.suggest && y.suggest[n]) || {};
    fillTerm({ year: yearId, n, name: 'Term ' + n, start: s.start || '', days: s.days || 60 });
    $('term-title').textContent = 'Add Term ' + n + ' · ' + y.name;
    $('term-save').textContent = 'Add term';
    $('term-more').hidden = true;
    $('term-current-note').hidden = true;
    open('modal-term', r);
  }

  function editTerm(id, r) {
    const t = TERMS[id]; if (!t) return;
    fillTerm(t);
    const label = t.name + ' · ' + t.yearName;
    $('term-title').textContent = 'Edit ' + label;
    $('term-save').textContent = 'Save term';
    $('term-current-note').hidden = !t.current;
    $('term-more').hidden = false;
    $('term-make-row').hidden = t.current;

    // Moving on to the very next term? The guided step also copies subject teachers.
    const isNext = CUR && t.year === CUR.year && t.n === CUR.n + 1;
    $('term-make').onclick = () => confirmAction({
      title: 'Make ' + label + ' current?',
      message: 'Score entry, report cards and the dashboard switch to it for everyone. Nothing is copied or deleted.'
        + (isNext ? '<br><br>Moving on to the next term? Use <a href="' + BASE + '/admin/transition?task=term" style="color:var(--clr-primary);font-weight:700;text-decoration:underline">Start the next term</a> instead. It copies the subject teachers too.' : ''),
      type: 'warning', confirmText: 'Make current'
    }, () => act('term_activate', { term_id: t.id }));

    const del = $('term-del');
    const why = t.current ? "It's the current term." : (t.holds ? 'It has ' + t.holds + '.' : '');
    del.disabled = !!why;
    $('term-del-text').textContent = why ? "Can't delete: " + why.charAt(0).toLowerCase() + why.slice(1) : 'Nothing has been recorded in it yet.';
    del.onclick = () => confirmAction({
      title: 'Delete ' + label + '?',
      message: 'Nothing has been recorded in this term, so nothing else is lost.',
      type: 'danger', confirmText: 'Delete term'
    }, () => act('term_delete', { term_id: t.id }));

    open('modal-term', r);
  }

  function suggestDays() {
    const box = $('term-days-suggest'), n = weekdays(f.start.value, f.end.value);
    if (!n || +f.days.value === n) { box.hidden = true; return; }
    box.innerHTML = 'Mon–Fri between these dates: ' + n + '. <button type="button">Use ' + n + '</button>';
    box.querySelector('button').onclick = () => { f.days.value = n; box.hidden = true; checkTerm(); };
    box.hidden = false;
  }

  function checkTerm(show = true) {
    const errs = [];
    const put = (input, msg) => { if (show || input.getAttribute('aria-invalid') === 'true') setErr(input, msg); if (msg) errs.push(input); };
    put(f.name, f.name.value.trim() ? '' : 'Give the term a name, like Term 1.');
    put(f.end, f.start.value && f.end.value && f.end.value <= f.start.value ? 'Must be after the start date (' + fmt(f.start.value) + ').' : '');
    const d = +f.days.value;
    put(f.days, !f.days.value ? 'Enter the number of school days.' : (d < 1 || d > 366 || !Number.isInteger(d) ? 'Use a whole number from 1 to 366.' : ''));
    put(f.next, f.next.value && f.end.value && f.next.value <= f.end.value ? 'Must be after this term ends (' + fmt(f.end.value) + ').' : '');
    put(f.start, '');
    return errs;
  }
  Object.values(f).forEach(i => i.addEventListener('change', () => { checkTerm(false); suggestDays(); }));
  f.name.addEventListener('input', () => checkTerm(false));
  tForm.addEventListener('submit', ev => {
    const errs = checkTerm(true);
    if (errs.length) { ev.preventDefault(); errs[0].focus(); return; }
    $('term-save').disabled = true; Loader.show();
  });

  // ── Make current / delete ──────────────────────────────────────
  function act(action, ids) {
    const form = $('form-act');
    form.elements._action.value = action;
    form.elements.year_id.value = ids.year_id || '';
    form.elements.term_id.value = ids.term_id || '';
    form.elements.return.value = '';
    Loader.show();
    form.submit();
  }

  // ── Wiring ─────────────────────────────────────────────────────
  document.addEventListener('click', ev => {
    const b = ev.target.closest('[data-edit-term], [data-add-term], [data-edit-year], [data-new-year]');
    if (!b) return;
    if (b.dataset.editTerm) editTerm(+b.dataset.editTerm);
    else if (b.dataset.addTerm) addTerm(+b.dataset.addTerm, +b.dataset.n);
    else if (b.dataset.editYear) editYear(+b.dataset.editYear);
    else newYear();
  });

  // Back from the browser's cache: buttons work again
  window.addEventListener('pageshow', ev => { if (ev.persisted) { Loader.hide(); $('year-save').disabled = false; $('term-save').disabled = false; } });

  // Opened from Session Transition (or a link): go straight to the right dialog.
  // Then tidy the address, so a refresh doesn't open it again.
  const auto = params.get('add_term') ? () => addTerm(+params.get('add_term'), +params.get('n') || 1, RETURN)
             : params.get('edit_term') ? () => editTerm(+params.get('edit_term'), RETURN)
             : params.get('add_year') ? () => newYear(params.get('add_year'), RETURN)
             : null;
  if (auto) { auto(); history.replaceState(null, '', location.pathname); }
});
</script>
