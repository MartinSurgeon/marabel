<?php
/**
 * Terminal Remarks (headteacher's comments)
 *
 * Pick a class, read each class teacher's remark, then type or choose the
 * headteacher's comment. Same layout and picker as the class teacher's page:
 * templates/layout/remarks_ui.php, assets/css/remarks.css, assets/js/remarks.js.
 */

$pageTitle = 'Headteacher Remarks';
include __DIR__ . '/../layout/header.php';
require_once __DIR__ . '/../layout/remarks_ui.php';

global $activeTerm, $classList, $studentList, $remarkGroups, $selectedClassId, $selectedClass, $resultsLocked;
$base      = defined('APP_BASE') ? APP_BASE : '';
$h         = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$classes   = $classList ?? [];
$students  = $studentList ?? [];
$total     = count($students);
$locked    = !empty($resultsLocked);
$maxLen    = RemarkBank::MAX_LENGTH;
$className = $selectedClass ? trim($selectedClass['class_name'] . ' ' . ($selectedClass['section'] ?? '')) : '';

$done = 0;
foreach ($students as $s) {
    if (trim((string)($s['headmaster_remark'] ?? '')) !== '') $done++;
}
$pct = $total ? round($done / $total * 100) : 0;
?>
<?= remark_assets() ?>

<!-- ── Page header ───────────────────────────────────────────── -->
<div class="mc-head">
  <div>
    <h1 class="mc-title">Headteacher Remarks</h1>
    <p class="mc-sub">Headteacher's comments for report cards · <?= $h($activeTerm['year_name'] . ' ' . $activeTerm['name']) ?></p>
  </div>
  <div id="save-indicator" class="mc-indicator" role="status" aria-live="polite"></div>
</div>

<!-- ── Class picker ──────────────────────────────────────────── -->
<form method="GET" action="<?= $base ?>/admin/remarks" class="card mc-filter">
  <div class="form-group">
    <label class="form-label" for="class-select">Class</label>
    <select id="class-select" name="class_id" class="form-control" onchange="this.form.submit()">
      <option value="">Choose a class…</option>
      <?php foreach ($classes as $c):
          $cName    = trim($c['class_name'] . ' ' . ($c['section'] ?? ''));
          $cTotal   = (int)$c['student_count'];
          $cDone    = (int)$c['done_count'];
          $progress = $cTotal === 0 ? 'no students' : ($cDone >= $cTotal ? '✓ all done' : $cDone . ' of ' . $cTotal . ' done');
      ?>
      <option value="<?= (int)$c['id'] ?>" <?= $selectedClassId == $c['id'] ? 'selected' : '' ?>>
        <?= $h($cName) ?> (<?= $h($c['level_name']) ?>) — <?= $h($progress) ?>
      </option>
      <?php endforeach; ?>
    </select>
  </div>
  <button type="submit" class="btn btn-secondary">Open class</button>
</form>

<?php if (!$selectedClassId): ?>
<div class="card mc-empty">
  <div class="mc-empty-icon"><?= remark_icon('class', 32) ?></div>
  <h2>Choose a class to start</h2>
  <p>Pick a class above. You will see each class teacher's remark next to the box for your comment, and can choose from ready-made remarks.</p>
</div>

<?php elseif (!$total): ?>
<div class="card mc-empty">
  <h2>No students in <?= $h($className) ?></h2>
  <p>There are no active students in this class yet.</p>
</div>

<?php else: ?>

<?php if ($locked): ?>
<div class="alert alert-warning mc-locked" role="note">
  <?= remark_icon('lock', 18) ?>
  <div>
    <strong>Results for <?= $h($className) ?> are published, so these remarks are read-only.</strong><br>
    To add or change a comment, unpublish the class under Publish Reports, then publish it again.
  </div>
</div>
<?php endif; ?>

<!-- ── Progress + how-to ──────────────────────────────────────── -->
<section class="card mc-summary is-single" aria-label="Progress for <?= $h($className) ?>">
  <div class="mc-progress">
    <div class="mc-progress-top">
      <span class="mc-progress-label">Comments written · <?= $h($className) ?></span>
      <span class="mc-progress-value"><strong id="count-remarks"><?= $done ?></strong> of <?= $total ?></span>
    </div>
    <div class="mc-bar" aria-hidden="true"><span id="bar-remarks" style="width:<?= $pct ?>%"></span></div>
  </div>
  <?php if (!$locked): ?>
  <p class="mc-hint">
    <?= remark_icon('info', 18) ?>
    <span>Read the class teacher's remark, then tap <strong>Choose a remark</strong> or type your own comment. Everything saves automatically.</span>
  </p>
  <?php endif; ?>
</section>

<!-- ── Students ───────────────────────────────────────────────── -->
<div class="card mc-card">
  <div class="mc-scroll">
    <table class="mc-table">
      <caption class="mc-sr">Class teacher's remarks and headteacher's comments for <?= $h($className) ?></caption>
      <thead>
        <tr>
          <th scope="col" class="mc-col-num">#</th>
          <th scope="col" class="mc-col-student">Student</th>
          <th scope="col" class="mc-col-context">Class teacher's remark</th>
          <th scope="col">Headteacher's comment</th>
          <th scope="col" class="mc-col-preview"><span class="mc-sr">Report card</span></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($students as $i => $s):
            $sid      = (int)$s['id'];
            $teacher  = trim((string)($s['teacher_remark'] ?? ''));
            $head     = (string)($s['headmaster_remark'] ?? '');
        ?>
        <tr class="manage-row" data-student-id="<?= $sid ?>" data-student-name="<?= $h($s['full_name']) ?>">
          <td class="mc-num"><?= $i + 1 ?></td>

          <td class="mc-student">
            <div class="mc-name"><?= $h($s['full_name']) ?></div>
            <div class="mc-id"><?= $h($s['student_id_number']) ?></div>
          </td>

          <td class="mc-context">
            <span class="mc-label">Class teacher's remark</span>
            <?php if ($teacher !== ''): ?>
              <p class="mc-context-text"><?= $h($teacher) ?></p>
            <?php else: ?>
              <p class="mc-context-text mc-context-none">Not written yet</p>
            <?php endif; ?>
          </td>

          <td class="mc-remark">
            <label class="mc-label" for="rem-<?= $sid ?>">Headteacher's comment</label>
            <textarea id="rem-<?= $sid ?>" rows="2" maxlength="<?= $maxLen ?>"
                      class="mc-input mc-remark-input manage-input" data-field="headmaster_remark" data-remark
                      aria-describedby="rem-<?= $sid ?>-status"
                      placeholder="<?= $locked ? 'No comment' : 'Type a comment, or choose one below' ?>"
                      <?= $locked ? 'disabled' : '' ?>><?= $h($head) ?></textarea>
            <?php if (!$locked): ?>
            <div class="mc-actions">
              <button type="button" class="btn btn-secondary mc-pick-btn" data-action="pick"
                      aria-haspopup="dialog" aria-controls="remark-picker">
                <?= remark_icon('remark', 18) ?> Choose a remark
              </button>
              <button type="button" class="btn btn-ghost btn-sm mc-keep-btn" data-action="keep" hidden
                      title="Add this comment to the quick list for next time">
                <?= remark_icon('bookmark', 14) ?> <span class="mc-keep-text">Save to quick remarks</span>
              </button>
              <span class="mc-count" aria-live="polite"></span>
            </div>
            <?php endif; ?>
            <span class="mc-status" id="rem-<?= $sid ?>-status" aria-live="polite"></span>
          </td>

          <td class="mc-preview">
            <a href="<?= $base ?>/report?student=<?= $sid ?>&amp;term=<?= (int)$activeTerm['id'] ?>"
               target="_blank" rel="noopener" class="mc-preview-link"
               title="Preview report card"
               aria-label="Preview report card for <?= $h($s['full_name']) ?> (opens in a new tab)">
              <?= remark_icon('eye', 20) ?><span class="mc-preview-text">Report</span>
            </a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (!$locked): ?>
<?php render_remark_picker($remarkGroups ?? [], RemarkBank::savedLabel('headmaster')); ?>
<script>
document.addEventListener('DOMContentLoaded', () => RemarkSheet.init({
  endpoint: <?= json_encode($base . '/admin/remarks?class_id=' . (int)$selectedClassId, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>,
  csrf:     <?= json_encode(CSRF::token(), JSON_HEX_TAG) ?>,
  maxLen:   <?= $maxLen ?>,
  total:    <?= $total ?>,
}));
</script>
<?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>
