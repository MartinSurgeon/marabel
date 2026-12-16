<?php
/**
 * System Check — run after uploading changes to the server.
 * Problems first, each with a plain-language fix; everything else folded away.
 */

$pageTitle = 'System Check';
include __DIR__ . '/../layout/header.php';

global $checkFiles, $checkDb, $checkData, $checkServer, $recentErrors, $errorLogPath, $telegramReady;
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$files          = $checkFiles ?? [];
$missingFiles   = array_values(array_filter($files, fn($f) => !$f['ok']));
$dbChecks       = $checkDb ?? [];
$dbProblems     = array_values(array_filter($dbChecks, fn($d) => $d['ok'] === false));
$serverChecks   = $checkServer ?? [];
$serverProblems = array_values(array_filter($serverChecks, fn($s) => !$s['ok']));
$dataChecks     = $checkData ?? [];
$dataProblems   = array_values(array_filter($dataChecks, fn($d) => !empty($d['items'])));
$problemCount   = count($missingFiles) + count($dbProblems) + count($serverProblems) + count($dataProblems);
$errors         = $recentErrors ?? [];

$tick  = '<span class="sc-ok" aria-label="OK">✓</span>';
$cross = '<span class="sc-bad" aria-label="Problem">✕</span>';
?>

<div class="sc-head">
  <div>
    <h1 class="sc-title">System Check</h1>
    <p class="sc-sub">Run this after uploading changes to the server. It lists anything missing that would stop a page from working.</p>
  </div>
  <div class="sc-actions">
    <a href="<?= defined('APP_BASE') ? APP_BASE : '' ?>/admin/telegram" class="btn btn-ghost"><?= !empty($telegramReady) ? 'Telegram alerts: on' : 'Get these alerts on Telegram' ?></a>
    <a href="" class="btn btn-secondary">Check again</a>
  </div>
</div>

<?php if ($problemCount === 0): ?>
<div class="alert alert-success sc-summary" role="status">
  <strong>Everything is in place.</strong> All files are on the server, every database update has been run and this term's school data looks right.
</div>
<?php else: ?>
<div class="alert alert-danger sc-summary" role="alert">
  <strong><?= $problemCount ?> problem<?= $problemCount === 1 ? '' : 's' ?> found.</strong>
  Fix the items marked ✕ below, then press <em>Check again</em>.
</div>
<?php endif; ?>

<!-- ── Files ─────────────────────────────────────────────────── -->
<section class="card sc-card" aria-labelledby="sc-files">
  <h2 class="sc-h2" id="sc-files">Files on the server</h2>
  <?php if ($missingFiles): ?>
    <p class="sc-help">Upload each file below from the project folder to the <strong>same path</strong> on the server (cPanel → File Manager). Upload new helper files <em>before</em> <code>index.php</code>.</p>
    <ul class="sc-list">
      <?php foreach ($missingFiles as $f): ?>
      <li class="sc-row is-bad"><?= $cross ?>
        <div><code class="sc-path"><?= $h($f['path']) ?></code><div class="sc-note">Needed for: <?= $h($f['purpose']) ?></div></div>
      </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="sc-line"><?= $tick ?> All <?= count($files) ?> required files are on the server.</p>
  <?php endif; ?>
  <details class="sc-details">
    <summary>Show all <?= count($files) ?> files checked</summary>
    <ul class="sc-list sc-compact">
      <?php foreach ($files as $f): ?>
      <li class="sc-row"><?= $f['ok'] ? $tick : $cross ?> <code class="sc-path"><?= $h($f['path']) ?></code></li>
      <?php endforeach; ?>
    </ul>
  </details>
</section>

<!-- ── Database ──────────────────────────────────────────────── -->
<section class="card sc-card" aria-labelledby="sc-db">
  <h2 class="sc-h2" id="sc-db">Database updates</h2>
  <?php if ($dbProblems): ?>
  <p class="sc-help">Open phpMyAdmin, choose the school database, open the <strong>SQL</strong> tab, paste the contents of the file named below and press <strong>Go</strong>. Run each file once.</p>
  <?php endif; ?>
  <ul class="sc-list">
    <?php foreach ($dbChecks as $d): ?>
    <li class="sc-row <?= $d['ok'] === false ? 'is-bad' : '' ?>">
      <?= $d['ok'] === null ? '<span class="sc-unknown" aria-label="Unknown">?</span>' : ($d['ok'] ? $tick : $cross) ?>
      <div>
        <?= $h($d['label']) ?>
        <?php if ($d['ok'] === false): ?><div class="sc-note">Run <code><?= $h($d['fix']) ?></code></div><?php endif; ?>
        <?php if ($d['ok'] === null): ?><div class="sc-note">Could not check on this server.</div><?php endif; ?>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<!-- ── School data ───────────────────────────────────────────── -->
<section class="card sc-card" aria-labelledby="sc-data-title" id="sc-data">
  <h2 class="sc-h2" id="sc-data-title">School data this term</h2>
  <ul class="sc-list">
    <?php foreach ($dataChecks as $d):
      $items = $d['items'];
      $bad   = !empty($items);
    ?>
    <li class="sc-row <?= $bad ? 'is-bad' : '' ?>">
      <?= $items === null ? '<span class="sc-unknown" aria-label="Unknown">?</span>' : ($bad ? $cross : $tick) ?>
      <div class="sc-grow">
        <?= $h($d['label']) ?><?= $bad ? ': <strong>' . count($items) . '</strong>' : '' ?>
        <?php if ($items === null): ?><div class="sc-note">Could not check on this server.</div><?php endif; ?>
        <?php if ($bad): ?>
          <div class="sc-note"><?= $h($d['fix']) ?></div>
          <ul class="sc-items">
            <?php foreach (array_slice($items, 0, 12) as $line): ?><li><?= $h($line) ?></li><?php endforeach; ?>
            <?php if (count($items) > 12): ?><li>… and <?= count($items) - 12 ?> more</li><?php endif; ?>
          </ul>
          <?php if ($d['key'] === 'leftovers'): ?>
            <form method="POST" action="" class="sc-inline-form">
              <?= CSRF::field() ?>
              <input type="hidden" name="_action" value="clear_leftovers">
              <button type="submit" class="btn btn-primary btn-sm">Clear them</button>
            </form>
          <?php elseif (!empty($d['link'])): ?>
            <a class="btn btn-secondary btn-sm sc-inline-form" href="<?= (defined('APP_BASE') ? APP_BASE : '') . $h($d['link']) ?>">Open the Teachers page</a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<!-- ── Server ────────────────────────────────────────────────── -->
<section class="card sc-card" aria-labelledby="sc-server">
  <h2 class="sc-h2" id="sc-server">Server</h2>
  <ul class="sc-list">
    <?php foreach ($serverChecks as $s): ?>
    <li class="sc-row <?= $s['ok'] ? '' : 'is-bad' ?>"><?= $s['ok'] ? $tick : $cross ?>
      <div><?= $h($s['label']) ?>: <strong><?= $h($s['value']) ?></strong>
        <?php if (!$s['ok']): ?><div class="sc-note">Ask the host (or cPanel → Select PHP Version) to enable this. PHP 8.1 or newer is required.</div><?php endif; ?>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<!-- ── Recent errors ─────────────────────────────────────────── -->
<section class="card sc-card" aria-labelledby="sc-errors">
  <h2 class="sc-h2" id="sc-errors">Recent errors</h2>
  <?php if (!$errorLogPath): ?>
    <p class="sc-help">This server does not write a PHP error log the app can read. Check cPanel → Errors instead.</p>
  <?php elseif (!$errors): ?>
    <p class="sc-line"><?= $tick ?> No fatal errors in the recent log.</p>
  <?php else: ?>
    <p class="sc-help">Newest first. Errors from before a fix was uploaded stay in the log — check the date. When a teacher reports a problem with a reference code, look for it here.</p>
    <ol class="sc-errors">
      <?php foreach ($errors as $line): ?>
      <li><code><?= $h(mb_strimwidth($line, 0, 400, '…')) ?></code></li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
  <?php if ($errorLogPath): ?><p class="sc-note">Log file: <code><?= $h($errorLogPath) ?></code></p><?php endif; ?>
</section>

<style>
.sc-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; flex-wrap:wrap; margin-bottom:1.25rem; }
.sc-title { margin:0; font-size:var(--text-2xl); font-weight:800; letter-spacing:-0.03em; color:var(--clr-text); }
.sc-sub { margin:.25rem 0 0; max-width:640px; font-size:var(--text-sm); color:var(--clr-text-muted); }
.sc-actions { display:flex; gap:.5rem; flex-wrap:wrap; }
.sc-summary { margin-bottom:1.25rem; }
.sc-card { margin-bottom:1.25rem; padding:1.25rem 1.5rem; }
.sc-card:hover { box-shadow:var(--shadow-sm); }
.sc-h2 { margin:0 0 .75rem; font-size:var(--text-lg); font-weight:700; color:var(--clr-text); }
.sc-help { margin:0 0 .75rem; font-size:var(--text-sm); line-height:1.55; color:var(--clr-text-muted); }
.sc-line { display:flex; align-items:center; gap:.5rem; margin:0; font-size:var(--text-sm); }
.sc-list { list-style:none; margin:0; padding:0; display:flex; flex-direction:column; gap:.5rem; }
.sc-row { display:flex; align-items:flex-start; gap:.6rem; font-size:var(--text-sm); line-height:1.5; }
.sc-row.is-bad { padding:.6rem .75rem; border-radius:var(--radius-sm); background:var(--clr-danger-bg); }
.sc-compact { gap:.2rem; margin-top:.75rem; }
.sc-ok, .sc-bad, .sc-unknown { display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; width:20px; height:20px; border-radius:50%; font-size:12px; font-weight:800; margin-top:1px; }
.sc-ok { background:var(--clr-success-bg); color:#047857; }
.sc-bad { background:#fee2e2; color:#b91c1c; }
.sc-unknown { background:var(--clr-warning-bg); color:#92400e; }
.sc-path { font-family:var(--font-mono); font-size:12.5px; overflow-wrap:anywhere; }
.sc-note { margin-top:.15rem; font-size:12.5px; color:var(--clr-text-muted); }
.sc-grow { flex:1; min-width:0; }
.sc-items { margin:.4rem 0 0; padding-left:1.1rem; font-size:12.5px; line-height:1.55; color:var(--clr-text); }
.sc-inline-form { display:inline-flex; margin-top:.6rem; }
.sc-details { margin-top:.9rem; font-size:var(--text-sm); }
.sc-details summary { cursor:pointer; color:var(--clr-primary-700); font-weight:600; }
.sc-errors { margin:0; padding-left:1.25rem; display:flex; flex-direction:column; gap:.5rem; }
.sc-errors code { font-family:var(--font-mono); font-size:12px; line-height:1.5; color:#7f1d1d; overflow-wrap:anywhere; white-space:pre-wrap; }
</style>

<?php include __DIR__ . '/../layout/footer.php'; ?>
