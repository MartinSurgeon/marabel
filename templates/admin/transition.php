<?php
/**
 * Session Transition — start the next term, or close the year and start the next one.
 *
 * One task at a time: pick it, read the checklist and what will happen, then
 * press Start. Red items must be fixed first (each has a button that goes
 * straight to the fix); amber items are worth a look but don't stop you.
 */
$pageTitle = 'Session Transition';
include __DIR__ . '/../layout/header.php';

global $transition;
$base = defined('APP_BASE') ? APP_BASE : '';
$tr   = $transition ?? ['current' => null, 'term' => null, 'year' => null, 'task' => 'term', 'recommended' => 'term', 'history' => []];
$cur  = $tr['current'];
$term = $tr['term'];
$year = $tr['year'];
$task = $tr['task'];
$e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);

$icon = function (string $name, int $size = 20): string {
    $paths = [
        'ok'    => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
        'warn'  => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z',
        'block' => 'M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z',
        'arrow' => 'M14 5l7 7m0 0l-7 7m7-7H3',
        'back'  => 'M10 19l-7-7m0 0l7-7m-7 7h18',
    ];
    return '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="' . $size . '" height="' . $size . '" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . $paths[$name] . '"/></svg>';
};

/** The checklist, with a button to each fix. */
$renderChecks = function (array $checks) use ($e, $icon, $base): void {
    $said = ['ok' => 'Ready', 'warn' => 'Worth a look', 'block' => 'Needs fixing'];
    echo '<ul class="tr-checks">';
    foreach ($checks as $c) {
        echo '<li class="tr-check is-' . $c['state'] . '">'
           . '<span class="tr-check-icon">' . $icon($c['state']) . '</span>'
           . '<div class="tr-check-body"><p class="tr-check-title"><span class="tr-sr">' . $said[$c['state']] . ': </span>' . $e($c['title']) . '</p>'
           . ($c['text'] !== '' ? '<p class="tr-check-text">' . $e($c['text']) . '</p>' : '')
           . '</div>'
           . ($c['href'] ? '<a class="btn btn-sm ' . ($c['state'] === 'block' ? 'btn-primary' : 'btn-outline') . ' tr-check-btn" href="' . $base . $e($c['href']) . '">' . $e($c['label']) . '</a>' : '')
           . '</li>';
    }
    echo '</ul>';
};

/** What the line above the Start button says. */
$goNote = function (array $checks, string $undo) use ($e): string {
    $states = array_column($checks, 'state');
    if (in_array('block', $states, true)) {
        return '<p class="tr-go-note is-block">Fix the item' . (count(array_keys($states, 'block')) > 1 ? 's' : '') . ' marked in red, then you can start.</p>';
    }
    return '<p class="tr-go-note">' . (in_array('warn', $states, true) ? 'The amber items won’t stop you. ' : 'Everything is ready. ') . $e($undo) . '</p>';
};
?>

<div class="tr-wrap">
  <a class="tr-back" href="<?= $base ?>/admin/years"><?= $icon('back', 16) ?> Academic Years &amp; Terms</a>
  <h1 class="tr-title">Start a new term or year</h1>
  <p class="tr-sub">Check the list, then start. Nothing changes until you press Start.</p>

<?php if (!$cur): ?>
  <div class="card tr-empty">
    <h2>There's no current term</h2>
    <p>Make a term current in Academic Years &amp; Terms first. Then come back here to move on from it.</p>
    <a class="btn btn-primary tr-btn" href="<?= $base ?>/admin/years">Open Academic Years &amp; Terms</a>
  </div>
<?php else:
    $range = SchoolCalendar::range($cur['start_date'], $cur['end_date']);
    $today = SchoolCalendar::today();
    $ends  = match (true) {
        !empty($cur['start_date']) && $cur['start_date'] > $today => 'starts ' . SchoolCalendar::relative($cur['start_date']),
        !empty($cur['end_date']) => ($cur['end_date'] < $today ? 'ended ' : 'ends ') . SchoolCalendar::relative($cur['end_date']),
        default => '',
    };
    $nextTermName = $term && $term['target'] ? $term['target']['name'] : 'Term ' . ($term['next_number'] ?? 2);
?>
  <p class="tr-now">
    <span class="tr-live" aria-hidden="true"></span>
    <span>Now: <strong><?= $e($cur['name']) ?> · <?= $e($cur['year_name']) ?></strong><?php if ($range !== ''): ?> · <?= $e($range) ?><?php endif; ?><?php if ($ends): ?> · <?= $e($ends) ?><?php endif; ?></span>
  </p>

  <fieldset class="tr-tasks">
    <legend class="tr-legend">What do you want to do?</legend>
    <div class="tr-task-list">
      <label class="tr-task<?= $task === 'term' ? ' is-on' : '' ?>">
        <input type="radio" name="task" value="term" class="tr-radio"<?= $task === 'term' ? ' checked' : '' ?>>
        <span class="tr-dot" aria-hidden="true"></span>
        <span class="tr-task-text">
          <span class="tr-task-title">Start the next term<?php if ($tr['recommended'] === 'term'): ?> <span class="tr-rec">Suggested</span><?php endif; ?></span>
          <span class="tr-task-flow">
            <?php if ($term['last']): ?>
              <?= $e($cur['name']) ?> is the last term of <?= $e($cur['year_name']) ?>
            <?php else: ?>
              <?= $e($cur['name']) ?> <?= $icon('arrow', 14) ?><span class="tr-sr"> to </span> <?= $e($nextTermName) ?> · <?= $e($cur['year_name']) ?>
            <?php endif; ?>
          </span>
        </span>
      </label>
      <label class="tr-task<?= $task === 'year' ? ' is-on' : '' ?>">
        <input type="radio" name="task" value="year" class="tr-radio"<?= $task === 'year' ? ' checked' : '' ?>>
        <span class="tr-dot" aria-hidden="true"></span>
        <span class="tr-task-text">
          <span class="tr-task-title">Start a new academic year<?php if ($tr['recommended'] === 'year'): ?> <span class="tr-rec">Suggested</span><?php endif; ?></span>
          <span class="tr-task-flow"><?= $e($cur['year_name']) ?> <?= $icon('arrow', 14) ?><span class="tr-sr"> to </span> <?= $e($year['next_name']) ?></span>
        </span>
      </label>
    </div>
  </fieldset>

  <!-- ── Next term ───────────────────────────────────────── -->
  <section class="card tr-panel" data-panel="term" aria-labelledby="term-h"<?= $task !== 'term' ? ' hidden' : '' ?>>
    <?php if ($term['last']): ?>
      <h2 class="tr-h" id="term-h"><?= $e($cur['name']) ?> is the last term of <?= $e($cur['year_name']) ?></h2>
      <p class="tr-text">To carry on, start the new academic year. It carries the classes, teachers and promoted students into <?= $e($year['next_name']) ?>.</p>
      <button type="button" class="btn btn-primary tr-btn" data-task="year">Start a new academic year instead</button>
    <?php else: ?>
      <h2 class="tr-h" id="term-h">Before you start</h2>
      <?php $renderChecks($term['checks']); ?>

      <?php if ($term['effects']): ?>
      <h2 class="tr-h">What happens</h2>
      <ul class="tr-effects"><?php foreach ($term['effects'] as $line): ?><li><?= $line ?></li><?php endforeach; ?></ul>
      <?php endif; ?>

      <form method="POST" action="<?= $base ?>/admin/transition" class="tr-go"
            data-title="Start <?= $e($nextTermName) ?>?"
            data-message="<?= $e("<b>{$e($nextTermName)} · {$e($cur['year_name'])}</b> becomes the current term for everyone"
                . ($term['copy'] > 0 ? ', and ' . SchoolCalendar::plural($term['copy'], 'subject teacher') . " " . ($term['copy'] === 1 ? 'is' : 'are') . " copied from {$e($cur['name'])}." : '.')) ?>">
        <?= CSRF::field() ?>
        <input type="hidden" name="_action" value="term_transition">
        <input type="hidden" name="source_term_id" value="<?= (int)$cur['id'] ?>">
        <input type="hidden" name="target_term_id" value="<?= (int)($term['target']['id'] ?? 0) ?>">
        <?= $goNote($term['checks'], "You can switch back later from Academic Years & Terms.") ?>
        <button type="submit" class="btn btn-primary tr-btn"<?= $term['blocked'] ? ' disabled' : '' ?>>
          Start <?= $e($nextTermName) ?> <?= $icon('arrow', 16) ?>
        </button>
      </form>
    <?php endif; ?>
  </section>

  <!-- ── New academic year ───────────────────────────────── -->
  <section class="card tr-panel" data-panel="year" aria-labelledby="year-h"<?= $task !== 'year' ? ' hidden' : '' ?>>
    <h2 class="tr-h" id="year-h">Before you start</h2>
    <?php $renderChecks($year['checks']); ?>

    <?php if ($year['effects']): ?>
    <h2 class="tr-h">What happens</h2>
    <ul class="tr-effects"><?php foreach ($year['effects'] as $line): ?><li><?= $line ?></li><?php endforeach; ?></ul>
    <?php endif; ?>

    <form method="POST" action="<?= $base ?>/admin/transition" class="tr-go"
          data-title="Start <?= $e($year['next_name']) ?>?"
          data-message="<?= $e("<b>{$e($cur['year_name'])}</b> closes and <b>{$e($year['next_name'])} · " . $e($year['target_term']['name'] ?? 'Term 1') . "</b> becomes the current term for everyone. Classes, teachers and students carry across as listed.") ?>">
      <?= CSRF::field() ?>
      <input type="hidden" name="_action" value="year_transition">
      <input type="hidden" name="source_year_id" value="<?= (int)$cur['academic_year_id'] ?>">
      <input type="hidden" name="target_year_id" value="<?= (int)($year['target']['id'] ?? 0) ?>">
      <input type="hidden" name="target_term_id" value="<?= (int)($year['target_term']['id'] ?? 0) ?>">
      <?= $goNote($year['checks'], "You can make {$cur['year_name']} current again later if needed.") ?>
      <button type="submit" class="btn btn-primary tr-btn"<?= $year['blocked'] ? ' disabled' : '' ?>>
        Start <?= $e($year['next_name']) ?> <?= $icon('arrow', 16) ?>
      </button>
    </form>
  </section>
<?php endif; ?>

<?php if (!empty($tr['history'])): ?>
  <section class="tr-history" aria-labelledby="hist-h">
    <h2 class="tr-h" id="hist-h">Recent changes</h2>
    <ol class="tr-hist">
      <?php foreach ($tr['history'] as $h): ?>
      <li>
        <span class="tr-hist-what"><?= $e($h['what']) ?></span>
        <span class="tr-hist-meta"><?= $e(SchoolCalendar::date($h['when'])) ?> · <?= $e($h['who']) ?></span>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>
<?php endif; ?>
</div>

<style>
.tr-wrap { max-width: 780px; }
.tr-wrap [hidden] { display: none !important; }
.tr-sr { position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0; }
.tr-back { display: inline-flex; align-items: center; gap: .4rem; min-height: 44px; margin-top: -.5rem; font-size: var(--text-sm); font-weight: 600; color: var(--clr-text-muted); text-decoration: none; }
.tr-back:hover { color: var(--clr-primary); }
.tr-title { margin: 0; font-size: var(--text-2xl); font-weight: 800; letter-spacing: -0.03em; color: var(--clr-text); }
.tr-sub { margin: .25rem 0 1.25rem; font-size: var(--text-sm); color: var(--clr-text-muted); }
.tr-text { margin: 0 0 1.25rem; font-size: var(--text-sm); color: var(--clr-text-muted); line-height: 1.55; }

/* Where we are now */
.tr-now { display: flex; align-items: baseline; gap: .6rem; margin: 0 0 1.5rem; padding: .7rem 1rem; border-radius: var(--radius-md); background: var(--clr-success-bg); font-size: var(--text-sm); line-height: 1.5; color: #065f46; }
.tr-now strong { color: #064e3b; }
.tr-live { display: inline-block; width: 8px; height: 8px; flex-shrink: 0; border-radius: 50%; background: var(--clr-success); box-shadow: 0 0 0 3px rgba(16, 185, 129, .2); transform: translateY(-1px); }

/* Pick the task */
.tr-tasks { margin: 0 0 1rem; padding: 0; border: 0; min-width: 0; }
.tr-legend { float: left; width: 100%; margin: 0 0 .6rem; padding: 0; font-size: var(--text-base); font-weight: 700; color: var(--clr-text); }
.tr-legend + * { clear: both; }
.tr-task-list { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
.tr-task { display: flex; align-items: flex-start; gap: .8rem; min-height: 72px; padding: .9rem 1rem; border: 1.5px solid var(--clr-border); border-radius: var(--radius-md); background: var(--clr-surface); cursor: pointer; transition: border-color var(--dur-fast), background var(--dur-fast); }
.tr-task:hover { border-color: var(--clr-primary-300); }
.tr-task.is-on { border-color: var(--clr-primary); background: var(--clr-primary-50); }
.tr-task:has(.tr-radio:focus-visible) { outline: 3px solid var(--clr-primary-300); outline-offset: 2px; }
.tr-radio { position: absolute; opacity: 0; width: 1px; height: 1px; margin: 0; pointer-events: none; }
.tr-dot { width: 20px; height: 20px; flex-shrink: 0; margin-top: 1px; border: 2px solid #94a3b8; border-radius: 50%; background: var(--clr-surface); display: inline-flex; align-items: center; justify-content: center; transition: border-color var(--dur-fast); }
.tr-dot::after { content: ''; width: 10px; height: 10px; border-radius: 50%; background: var(--clr-primary); transform: scale(0); transition: transform var(--dur-fast) var(--ease); }
.tr-radio:checked + .tr-dot { border-color: var(--clr-primary); }
.tr-radio:checked + .tr-dot::after { transform: scale(1); }
.tr-task-text { display: flex; flex-direction: column; min-width: 0; }
.tr-task-title { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; font-size: 15px; font-weight: 700; color: var(--clr-text); line-height: 1.35; }
.tr-task-flow { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem; margin-top: .2rem; font-size: 13px; color: var(--clr-text-muted); line-height: 1.4; }
.tr-task-flow svg { flex-shrink: 0; }
.tr-rec { padding: 1px 8px; border-radius: 99px; background: var(--clr-success-bg); color: #047857; font-size: 11px; font-weight: 700; }

/* The task */
.tr-panel { padding: 1.5rem; }
.tr-panel:hover, .tr-empty:hover { box-shadow: var(--shadow-sm); }
.tr-h { margin: 0 0 .75rem; font-size: var(--text-base); font-weight: 700; color: var(--clr-text); }
.tr-checks { list-style: none; margin: 0 0 1.5rem; padding: 0; border: 1px solid var(--clr-border); border-radius: var(--radius-md); overflow: hidden; }
.tr-check { display: flex; align-items: flex-start; gap: .75rem; padding: .85rem 1rem; }
.tr-check + .tr-check { border-top: 1px solid var(--clr-border); }
.tr-check-icon { display: inline-flex; flex-shrink: 0; margin-top: 1px; }
.tr-check.is-ok .tr-check-icon { color: var(--clr-success); }
.tr-check.is-warn { background: #fffcf2; }
.tr-check.is-warn .tr-check-icon { color: var(--clr-warning); }
.tr-check.is-block { background: var(--clr-danger-bg); }
.tr-check.is-block .tr-check-icon { color: var(--clr-danger); }
.tr-check.is-block .tr-check-title { color: #991b1b; }
.tr-check-body { flex: 1; min-width: 0; }
.tr-check-title { margin: 0; font-size: var(--text-sm); font-weight: 700; color: var(--clr-text); line-height: 1.45; }
.tr-check-text { margin: .15rem 0 0; font-size: 13px; color: var(--clr-text-muted); line-height: 1.5; }
.tr-check-btn { flex-shrink: 0; align-self: center; min-height: 40px; }
.tr-check-btn.btn-outline { background: var(--clr-surface); }

.tr-effects { list-style: none; margin: 0 0 1.5rem; padding: 0; display: flex; flex-direction: column; gap: .55rem; }
.tr-effects li { position: relative; padding-left: 1.4rem; font-size: var(--text-sm); line-height: 1.55; color: var(--clr-text); }
.tr-effects li::before { content: ''; position: absolute; left: .3rem; top: .6em; width: 7px; height: 7px; border-radius: 50%; background: var(--clr-primary-300); }

.tr-go { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding-top: 1.25rem; border-top: 1px solid var(--clr-border); }
.tr-go-note { margin: 0; font-size: 13px; line-height: 1.5; color: var(--clr-text-muted); }
.tr-go-note.is-block { color: #991b1b; font-weight: 600; }
.tr-btn { min-height: 48px; padding-left: 1.5rem; padding-right: 1.5rem; flex-shrink: 0; justify-content: center; }
.tr-btn:disabled { opacity: .5; cursor: not-allowed; box-shadow: none; }

.tr-empty { padding: 2.5rem 1.5rem; text-align: center; }
.tr-empty h2 { margin: 0 0 .4rem; font-size: 1.25rem; font-weight: 800; color: var(--clr-text); }
.tr-empty p { max-width: 44ch; margin: 0 auto 1.25rem; font-size: var(--text-sm); color: var(--clr-text-muted); }

/* What changed before */
.tr-history { margin-top: 2rem; }
.tr-hist { list-style: none; margin: 0; padding: 0; }
.tr-hist li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .15rem 1rem; padding: .65rem 0; border-bottom: 1px solid var(--clr-border); font-size: var(--text-sm); color: var(--clr-text); }
.tr-hist-meta { font-size: 12px; color: var(--clr-text-muted); }

@media (max-width: 640px) {
    .tr-task-list { grid-template-columns: 1fr; }
    .tr-panel { padding: 1.1rem 1rem; }
    .tr-check { flex-wrap: wrap; }
    .tr-check-body { flex-basis: calc(100% - 20px - .75rem); }   /* the button drops below the text */
    .tr-check-btn { margin-left: calc(20px + .75rem); align-self: flex-start; }
    .tr-go { flex-direction: column; align-items: stretch; }
    .tr-btn { width: 100%; }
}
@media (prefers-reduced-motion: reduce) {
    .tr-task, .tr-dot, .tr-dot::after { transition: none; }
}
</style>

<script>
(() => {
  const radios = document.querySelectorAll('.tr-radio');
  const panels = document.querySelectorAll('[data-panel]');

  function show(task) {
    radios.forEach(r => { r.checked = r.value === task; r.closest('.tr-task').classList.toggle('is-on', r.checked); });
    panels.forEach(p => { p.hidden = p.dataset.panel !== task; });
    const url = new URL(location.href);
    url.searchParams.set('task', task);
    history.replaceState(null, '', url);
  }
  radios.forEach(r => r.addEventListener('change', () => show(r.value)));
  document.querySelectorAll('[data-task]').forEach(b => b.addEventListener('click', () => {
    show(b.dataset.task);
    document.querySelector('.tr-task.is-on .tr-radio')?.focus();
  }));

  // Start: say once more what happens, then send (one click only)
  document.querySelectorAll('form.tr-go').forEach(form => {
    const btn = form.querySelector('.tr-btn');
    const label = btn.innerHTML;
    const blocked = btn.disabled;   // a red item: stays disabled
    form.addEventListener('submit', ev => {
      ev.preventDefault();
      if (btn.disabled) return;
      confirmAction({
        title: form.dataset.title,
        message: form.dataset.message,
        type: 'warning',
        confirmText: btn.textContent.trim(),
      }, () => {
        btn.disabled = true;
        btn.textContent = 'Starting…';
        Loader.show();
        form.submit();
      });
    });
    // Back from the browser's cache: the button works again
    window.addEventListener('pageshow', ev => {
      if (ev.persisted) { Loader.hide(); btn.innerHTML = label; btn.disabled = blocked; }
    });
  });
})();
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>
