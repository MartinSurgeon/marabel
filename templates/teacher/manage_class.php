<?php
/**
 * Class Management Template (Attendance & Class Teacher's Remarks)
 *
 * Desktop: one table row per student.  Phones (≤768px): one card per student.
 * Remarks can be typed, or picked from the grouped quick-remark sheet.
 * Shared look and behaviour: templates/layout/remarks_ui.php,
 * assets/css/remarks.css and assets/js/remarks.js.
 */

$pageTitle = 'Attendance & Remarks';
include __DIR__ . '/../layout/header.php';
require_once __DIR__ . '/../layout/remarks_ui.php';

global $activeTerm, $targetClass, $studentList, $attData, $remData, $remarkGroups, $resultsLocked;
$base       = defined('APP_BASE') ? APP_BASE : '';
$h          = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$totalDays  = (int)$activeTerm['total_school_days'];
$className  = trim($targetClass['class_name'] . ' ' . ($targetClass['section'] ?? ''));
$total      = count($studentList);
$locked     = !empty($resultsLocked);
$maxLen     = RemarkBank::MAX_LENGTH;

// Progress counts for the summary
$remarksDone = 0;
$attDone     = 0;
foreach ($studentList as $s) {
    if (trim((string)($remData[$s['id']]['teacher_remark'] ?? '')) !== '') $remarksDone++;
    if (($attData[$s['id']] ?? null) !== null && $attData[$s['id']] !== '') $attDone++;
}
$pct = fn(int $n) => $total ? round($n / $total * 100) : 0;
?>
<?= remark_assets() ?>

<!-- ── Page header ───────────────────────────────────────────── -->
<div class="mc-head">
  <div class="mc-head-main">
    <a href="<?= $base ?>/teacher" class="mc-back" aria-label="Back to dashboard"><?= remark_icon('back', 18) ?></a>
    <div>
      <h1 class="mc-title">Attendance &amp; Remarks</h1>
      <p class="mc-sub">
        <strong><?= $h($className) ?></strong>
        <span aria-hidden="true">·</span>
        <?= $h($activeTerm['year_name'] . ' ' . $activeTerm['name']) ?>
      </p>
    </div>
  </div>
  <div id="save-indicator" class="mc-indicator" role="status" aria-live="polite"></div>
</div>

<?php if ($locked): ?>
<div class="alert alert-warning mc-locked" role="note">
  <?= remark_icon('lock', 18) ?>
  <div>
    <strong>Results for <?= $h($className) ?> are published, so this page is read-only.</strong><br>
    Ask the admin to unpublish the class if a remark or attendance figure needs changing.
  </div>
</div>
<?php endif; ?>

<?php if (!$total): ?>
<div class="card mc-empty">
  <h2>No students in this class yet</h2>
  <p>When the admin adds active students to <?= $h($className) ?>, they will appear here for attendance and remarks.</p>
</div>
<?php else: ?>

<!-- ── Progress + how-to ──────────────────────────────────────── -->
<section class="card mc-summary" aria-label="Progress for this class">
  <div class="mc-progress">
    <div class="mc-progress-top">
      <span class="mc-progress-label">Remarks written</span>
      <span class="mc-progress-value"><strong id="count-remarks"><?= $remarksDone ?></strong> of <?= $total ?></span>
    </div>
    <div class="mc-bar" aria-hidden="true"><span id="bar-remarks" style="width:<?= $pct($remarksDone) ?>%"></span></div>
  </div>
  <div class="mc-progress">
    <div class="mc-progress-top">
      <span class="mc-progress-label">Attendance entered</span>
      <span class="mc-progress-value"><strong id="count-att"><?= $attDone ?></strong> of <?= $total ?></span>
    </div>
    <div class="mc-bar" aria-hidden="true"><span id="bar-att" style="width:<?= $pct($attDone) ?>%"></span></div>
  </div>
  <?php if (!$locked): ?>
  <p class="mc-hint">
    <?= remark_icon('info', 18) ?>
    <span>Tap <strong>Choose a remark</strong> to pick a ready-made remark, or type your own. Everything saves automatically.</span>
  </p>
  <?php endif; ?>
</section>

<!-- ── Students ───────────────────────────────────────────────── -->
<div class="card mc-card">
  <div class="mc-scroll">
    <table class="mc-table">
      <caption class="mc-sr">Attendance and class teacher's remarks for <?= $h($className) ?></caption>
      <thead>
        <tr>
          <th scope="col" class="mc-col-num">#</th>
          <th scope="col" class="mc-col-student">Student</th>
          <th scope="col" class="mc-col-att">Days present <span class="mc-th-sub">of <?= $totalDays ?></span></th>
          <th scope="col">Class teacher's remark</th>
          <th scope="col" class="mc-col-preview"><span class="mc-sr">Report card</span></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($studentList as $i => $s):
            $sid    = (int)$s['id'];
            $remark = (string)($remData[$sid]['teacher_remark'] ?? '');
            $days   = $attData[$sid] ?? '';
        ?>
        <tr class="manage-row" data-student-id="<?= $sid ?>" data-student-name="<?= $h($s['full_name']) ?>">
          <td class="mc-num"><?= $i + 1 ?></td>

          <td class="mc-student">
            <div class="mc-name"><?= $h($s['full_name']) ?></div>
            <div class="mc-id"><?= $h($s['student_id_number']) ?></div>
          </td>

          <td class="mc-att">
            <div class="mc-att-field">
              <label class="mc-label" for="att-<?= $sid ?>">Days present <span class="mc-label-sub">of <?= $totalDays ?></span></label>
              <input id="att-<?= $sid ?>" type="number" inputmode="numeric" pattern="[0-9]*"
                     min="0" max="<?= $totalDays ?>" step="1"
                     class="mc-input mc-att-input manage-input" data-field="days_present"
                     aria-describedby="att-<?= $sid ?>-status"
                     value="<?= $h($days) ?>" <?= $locked ? 'disabled' : '' ?>>
            </div>
            <span class="mc-status" id="att-<?= $sid ?>-status" aria-live="polite"></span>
          </td>

          <td class="mc-remark">
            <label class="mc-label" for="rem-<?= $sid ?>">Class teacher's remark</label>
            <textarea id="rem-<?= $sid ?>" rows="2" maxlength="<?= $maxLen ?>"
                      class="mc-input mc-remark-input manage-input" data-field="teacher_remark" data-remark
                      aria-describedby="rem-<?= $sid ?>-status"
                      placeholder="<?= $locked ? 'No remark' : 'Type a remark, or choose one below' ?>"
                      <?= $locked ? 'disabled' : '' ?>><?= $h($remark) ?></textarea>
            <?php if (!$locked): ?>
            <div class="mc-actions">
              <button type="button" class="btn btn-secondary mc-pick-btn" data-action="pick"
                      aria-haspopup="dialog" aria-controls="remark-picker">
                <?= remark_icon('remark', 18) ?> Choose a remark
              </button>
              <button type="button" class="btn btn-ghost btn-sm mc-keep-btn" data-action="keep" hidden
                      title="Add this remark to the quick list so any teacher can pick it next time">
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
<?php endif; ?>

<?php if ($total && !$locked): ?>
<?php render_remark_picker($remarkGroups ?? [], RemarkBank::savedLabel('teacher')); ?>
<script>
document.addEventListener('DOMContentLoaded', () => RemarkSheet.init({
  endpoint:  <?= json_encode($base . '/teacher/class?id=' . (int)$targetClass['id'], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>,
  csrf:      <?= json_encode(CSRF::token(), JSON_HEX_TAG) ?>,
  maxLen:    <?= $maxLen ?>,
  total:     <?= $total ?>,
  totalDays: <?= $totalDays ?>,
}));
</script>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>
