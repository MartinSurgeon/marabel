<?php
/**
 * Score Entry Grid Template
 */

$pageTitle = 'Score Entry';
include __DIR__ . '/../layout/header.php';

global $classSub, $studentList, $sbaData, $examData;
$base = defined('APP_BASE') ? APP_BASE : '';
?>

<?php if (isset($classSub)): ?>
<!-- ── Grid Header ────────────────────────────────────────── -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4 animate-fade-in" style="position: relative; z-index: 20;">
  <div>
    <div class="flex items-center gap-2 mb-1">
      <a href="<?= $base ?>/teacher/scores" class="btn btn-ghost btn-xs" style="padding:4px; margin-left:-8px;" title="Back to Subjects">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
      </a>
      <h1 class="m-0" style="font-size:var(--text-2xl); font-weight:800; letter-spacing:-0.03em; color:var(--clr-text);">
        <?= htmlspecialchars($classSub['subject_name']) ?>
      </h1>
    </div>
    <p class="text-muted m-0" style="font-size:var(--text-sm);">
      Class: <strong><?= htmlspecialchars($classSub['class_name'] . ' ' . ($classSub['section'] ?? '')) ?></strong> 
      · Term: <strong><?= Session::get('active_term', 'Current') ?></strong>
    </p>
  </div>
  
  <div class="flex items-center gap-3 flex-wrap">
    <div id="save-indicator" class="flex items-center gap-2 px-4 py-2 rounded-full border border-transparent transition-all" style="font-size:12px; font-weight:700;">
       <!-- Dynamically filled by JS -->
    </div>

    <!-- ── Check Missing Scores ── -->
    <button id="check-scores-btn" onclick="runMissingCheck()"
      style="display:inline-flex; align-items:center; gap:6px; padding:8px 14px; font-size:12px; font-weight:700; border-radius:var(--radius-full); border:1.5px solid #f59e0b; background:#fffbeb; color:#b45309; cursor:pointer; transition:background 0.15s;"
      onmouseover="this.style.background='#fef3c7'" onmouseout="this.style.background='#fffbeb'"
      title="Find students with unfilled score fields">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" width="14" height="14">
        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
      </svg>
      Check Scores
    </button>

    <!-- ── Export Dropdown ── -->
    <div class="dropdown relative" id="export-dropdown-wrap">
      <button id="export-btn" class="btn btn-primary" style="border-radius:var(--radius-full); gap:0.5rem;" title="Export score list">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" width="16" height="16">
          <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
        </svg>
        Export
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="13" height="13">
          <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
        </svg>
      </button>
      <div id="export-dd" class="hidden absolute right-0 mt-2 w-64 bg-white rounded-xl shadow-xl border border-slate-200 z-50 overflow-hidden animate-fade-in">

        <!-- ── Print Section label ── -->
        <div style="padding:6px 14px 4px; font-size:9px; font-weight:800; text-transform:uppercase; letter-spacing:0.07em; color:var(--clr-text-muted); border-bottom:1px solid #f3f4f6;">Print Options</div>

        <!-- Print Class List (Simplified Portrait) -->
        <a href="<?= $base ?>/teacher/export-scores?id=<?= (int)$classSub['id'] ?>&format=pdf"
           target="_blank"
           id="export-pdf-link"
           style="display:flex; align-items:center; gap:10px; padding:11px 16px; font-size:12px; font-weight:700; color:#6d28d9; background:#f5f3ff; border-bottom:1px solid #ede9fe; text-decoration:none;"
           onmouseover="this.style.background='#ede9fe'" onmouseout="this.style.background='#f5f3ff'">
          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="16" height="16">
            <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
          </svg>
          <span>
            Print Class List
            <span style="display:block; font-size:10px; font-weight:500; color:#7c3aed; margin-top:1px;">Portrait · Name, ID, Components &amp; Exam</span>
          </span>
        </a>

        <!-- Print Full SBA Score Sheet (Landscape) -->
        <a href="<?= $base ?>/teacher/export-scores?id=<?= (int)$classSub['id'] ?>&format=pdf&layout=full"
           target="_blank"
           id="export-pdf-full-link"
           style="display:flex; align-items:center; gap:10px; padding:11px 16px; font-size:12px; font-weight:700; color:var(--clr-text); border-bottom:1px solid #f3f4f6; text-decoration:none;"
           onmouseover="this.style.background='#f9fafb'" onmouseout="this.style.background='transparent'">
          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="16" height="16" style="color:#6d28d9;">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
          </svg>
          <span>
            Print Full Score Sheet
            <span style="display:block; font-size:10px; font-weight:500; color:#555; margin-top:1px;">Landscape · Full SBA + Exam breakdown</span>
          </span>
        </a>

        <!-- ── Download Section label ── -->
        <div style="padding:6px 14px 4px; font-size:9px; font-weight:800; text-transform:uppercase; letter-spacing:0.07em; color:var(--clr-text-muted); border-bottom:1px solid #f3f4f6;">Download</div>

        <!-- CSV -->
        <a href="<?= $base ?>/teacher/export-scores?id=<?= (int)$classSub['id'] ?>&format=csv"
           id="export-csv-link"
           style="display:flex; align-items:center; gap:10px; padding:11px 16px; font-size:12px; font-weight:700; color:var(--clr-text); border-bottom:1px solid #f3f4f6; text-decoration:none;"
           onmouseover="this.style.background='#f9fafb'" onmouseout="this.style.background='transparent'">
          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="16" height="16" style="color:#16a34a;">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
          </svg>
          Download CSV
        </a>

        <!-- Excel -->
        <a href="<?= $base ?>/teacher/export-scores?id=<?= (int)$classSub['id'] ?>&format=excel"
           id="export-excel-link"
           style="display:flex; align-items:center; gap:10px; padding:11px 16px; font-size:12px; font-weight:700; color:var(--clr-text); text-decoration:none;"
           onmouseover="this.style.background='#f9fafb'" onmouseout="this.style.background='transparent'">
          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="16" height="16" style="color:#15803d;">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
          </svg>
          Download Excel (.xlsx)
        </a>
      </div>
    </div>

    <!-- ── Preview Reports Dropdown ── -->
    <div class="dropdown relative">
      <button id="preview-btn" class="btn btn-outline" style="border-radius:var(--radius-full); gap:0.5rem;">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="18" height="18"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
        Preview Reports
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="14" height="14"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
      </button>
      <div id="preview-dropdown" class="hidden absolute right-0 mt-2 w-64 max-h-96 overflow-y-auto bg-white rounded-xl shadow-xl border border-slate-200 z-50 animate-fade-in">
        <div class="p-3 border-b border-slate-100 sticky top-0 bg-white z-10">
          <input type="text" placeholder="Search student..." class="w-full p-2 text-xs border border-slate-200 rounded-lg" oninput="const q=this.value.toLowerCase(); this.parentElement.nextElementSibling.querySelectorAll('a').forEach(a=>a.style.display=a.textContent.toLowerCase().includes(q)?'':'none')">
        </div>
        <div class="py-1">
          <?php foreach ($studentList as $s): ?>
            <a href="<?= $base ?>/report?student=<?= $s['id'] ?>&term=<?= $classSub['term_id'] ?>" target="_blank" class="block px-4 py-2 text-xs hover:bg-slate-50 transition-colors border-b border-slate-100 last:border-0" style="color:var(--clr-text); font-weight:600;">
              <?= htmlspecialchars($s['full_name']) ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>


<!-- ── Score Grid ─────────────────────────────────────────── -->
<div class="card" style="padding:0; overflow:hidden; border:1px solid var(--clr-border);">
  <div style="overflow-x:auto; max-height:calc(100vh - 280px); overflow-y:auto;">
    <table class="table-sba" style="width:100%; border-collapse:collapse; min-width:1000px;">
      <thead style="position:sticky; top:0; z-index:10; background:var(--clr-surface-2); box-shadow:0 1px 0 var(--clr-border);">
        <tr>
          <th style="width:50px; text-align:center; padding:1rem;">#</th>
          <th style="width:280px; text-align:left; padding:1rem; position:sticky; left:0; background:inherit; z-index:11; border-right:1px solid var(--clr-border);">
            <div style="display:flex; justify-content:space-between; align-items:center;">
              <span>Student Name</span>
              <button id="sort-names" type="button" class="sort-names-btn" title="Sort names" aria-label="Names sorted A to Z. Tap to sort Z to A.">A–Z</button>
            </div>
          </th>
          <th style="width:100px; text-align:center; padding:1rem;">Class Test (15)</th>
          <th style="width:100px; text-align:center; padding:1rem;">Group Work (15)</th>
          <th style="width:100px; text-align:center; padding:1rem;">Project (15)</th>
          <th style="width:100px; text-align:center; padding:1rem;">Indiv. Test (15)</th>
          <th style="width:100px; text-align:center; padding:1rem; background:rgba(var(--clr-primary-rgb), 0.03);">SBA (60)</th>
          <th style="width:100px; text-align:center; padding:1rem; background:rgba(var(--clr-primary-rgb), 0.06);">SBA (50%)</th>
          <th style="width:120px; text-align:center; padding:1rem; border-left:2px solid var(--clr-border);">Exam (100)</th>
          <th style="width:100px; text-align:center; padding:1rem; background:rgba(var(--clr-primary-rgb), 0.1);">Exam (50%)</th>
          <th style="width:100px; text-align:center; padding:1rem; font-weight:900; background:var(--clr-primary); color:white;">Total (100)</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($studentList as $index => $s): 
            $sba = $sbaData[$s['id']] ?? [];
            $exam = $examData[$s['id']] ?? [];
        ?>
        <tr data-student-id="<?= $s['id'] ?>" class="score-row hover:bg-slate-50 transition-colors">
          <td class="row-index" style="text-align:center; color:var(--clr-text-muted); font-size:12px;"><?= $index + 1 ?></td>
          <td style="padding:0.75rem 1rem; position:sticky; left:0; background:white; z-index:5; border-right:1px solid var(--clr-border);">
            <div class="student-name" style="font-weight:700; color:var(--clr-text); font-size:14px;"><?= htmlspecialchars($s['full_name']) ?></div>
            <div style="font-size:10px; color:var(--clr-text-muted); font-weight:600;"><?= $s['student_id_number'] ?></div>
          </td>
          
          <td style="padding:0;">
            <input type="number" step="any" min="0" max="15" 
                   class="score-input" data-field="class_test" 
                   value="<?= isset($sba['class_test']) ? (float)$sba['class_test'] : '' ?>" 
                   onfocus="this.select()">
          </td>
          <td style="padding:0;">
            <input type="number" step="any" min="0" max="15" 
                   class="score-input" data-field="group_work" 
                   value="<?= isset($sba['group_work']) ? (float)$sba['group_work'] : '' ?>" 
                   onfocus="this.select()">
          </td>
          <td style="padding:0;">
            <input type="number" step="any" min="0" max="15" 
                   class="score-input" data-field="project" 
                   value="<?= isset($sba['project']) ? (float)$sba['project'] : '' ?>" 
                   onfocus="this.select()">
          </td>
          <td style="padding:0;">
            <input type="number" step="any" min="0" max="15" 
                   class="score-input" data-field="individual_test" 
                   value="<?= isset($sba['individual_test']) ? (float)$sba['individual_test'] : '' ?>" 
                   onfocus="this.select()">
          </td>
          
          <!-- SBA Totals (Readonly) -->
          <td style="text-align:center; background:rgba(var(--clr-primary-rgb), 0.03); font-weight:700;">
            <span class="sub-total"><?= $sba['sub_total'] ?? '0' ?></span>
          </td>
          <td style="text-align:center; background:rgba(var(--clr-primary-rgb), 0.06); font-weight:800; color:var(--clr-primary);">
            <span class="scaled-sba"><?= $sba['class_score'] ?? '0' ?></span>
          </td>
          
          <!-- Exam -->
          <td style="padding:0; border-left:2px solid var(--clr-border);">
            <input type="number" step="any" min="0" max="100" 
                   class="score-input" data-field="raw_score" 
                   value="<?= isset($exam['raw_score']) ? (float)$exam['raw_score'] : '' ?>" 
                   onfocus="this.select()">
          </td>
          <td style="text-align:center; background:rgba(var(--clr-primary-rgb), 0.1); font-weight:800; color:var(--clr-primary-300);">
            <span class="scaled-exam"><?= $exam['exam_score'] ?? '0' ?></span>
          </td>
          
          <!-- Overall -->
          <td style="text-align:center; background:rgba(var(--clr-primary-rgb), 0.03); font-weight:900; font-size:1.1rem; border-left:1px solid var(--clr-border);">
            <span class="overall-total"><?= round(($sba['class_score'] ?? 0) + ($exam['exam_score'] ?? 0), 0) ?></span>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php else: /* SELECTION VIEW (Moved from Old Dashboard) */ ?>
  <?php global $activeTerm, $assignedBundles; ?>
  
  <div class="flex justify-between items-center mb-8 gap-4 animate-fade-in">
    <div>
      <h1 class="m-0" style="font-size:var(--text-2xl); font-weight:800; letter-spacing:-0.03em; color:var(--clr-text);">Score Entry Hub</h1>
      <p class="text-muted m-0" style="font-size:var(--text-sm);">Select a subject below to enter student scores and track completion.</p>
    </div>
    <div class="flex items-center gap-3">
      <?php if (!empty($assignedBundles)): ?>
      <!-- Bulk Print All Class Lists -->
      <a href="<?= $base ?>/teacher/export-scores?id=all&format=pdf"
         target="_blank"
         id="bulk-print-btn"
         title="Print class lists for all your assigned subjects"
         style="display:inline-flex; align-items:center; gap:7px; padding:8px 16px; font-size:12px; font-weight:700; color:#6d28d9; background:#f5f3ff; border:1.5px solid #ede9fe; border-radius:var(--radius-full); text-decoration:none; transition:background 0.15s;"
         onmouseover="this.style.background='#ede9fe'" onmouseout="this.style.background='#f5f3ff'">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" width="15" height="15">
          <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
        </svg>
        Print All Class Lists
      </a>
      <?php endif; ?>
      <div style="font-size: 13px; font-weight: 700; color: var(--clr-primary); background: var(--clr-primary-50); padding: 0.5rem 1rem; border-radius: var(--radius-full);">
         <?= htmlspecialchars($activeTerm['year_name'] ?? '') ?> · <?= htmlspecialchars($activeTerm['name'] ?? '') ?>
      </div>
    </div>
  </div>

  <?php if (empty($assignedBundles)): ?>
    <div class="card flex flex-col items-center justify-center py-12 text-center" style="border-style: dashed;">
        <div style="color: var(--clr-border); margin-bottom: 1rem;">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" width="48" height="48"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 012-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
        </div>
        <h3 style="font-weight: 700; color: var(--clr-text);">No assignments found</h3>
        <p class="text-muted text-sm">You haven't been assigned any classes for score entry this term.</p>
    </div>
  <?php else: ?>
    <?php
      // A class showing the same subject twice: label each with its level so they can be told apart
      $sameNameCount = [];
      foreach ($assignedBundles as $b) {
          $k = $b['class_name'] . '|' . $b['section'] . '|' . $b['subject_name'];
          $sameNameCount[$k] = ($sameNameCount[$k] ?? 0) + 1;
      }
    ?>
    <div class="grid" style="grid-template-columns: repeat(auto-fill, minmax(min(320px, 100%), 1fr)); gap: 1.5rem;">
      <?php foreach ($assignedBundles as $b):
          $totalSt    = (int)$b['student_count'];
          $sbaDone    = (int)$b['sba_completed_count'];   // all 4 components entered
          $sbaPartly  = (int)($b['sba_partial_count'] ?? 0); // some, not all, entered
          $examDone   = (int)$b['exam_completed_count'];
          $isComplete = ($totalSt > 0 && $sbaDone >= $totalSt && $examDone >= $totalSt);
          
          // Round down: 100% only when every student is done
          $sbaPercent  = ($totalSt > 0) ? (int)min(100, floor(($sbaDone  / $totalSt) * 100)) : 0;
          $examPercent = ($totalSt > 0) ? (int)min(100, floor(($examDone / $totalSt) * 100)) : 0;
      ?>
      <div class="card hover-lift animate-fade-in" style="padding:0; overflow:hidden; border:1px solid var(--clr-border); display:flex; flex-direction:column;">
        <div style="padding:1.5rem; background:var(--clr-surface-2); border-bottom:1px solid var(--clr-border);">
          <div style="font-size:10px; font-weight:800; color:var(--clr-primary); text-transform:uppercase; letter-spacing:0.06em; margin-bottom:0.5rem;">
            <?= htmlspecialchars($b['level_name']) ?>
          </div>
          <h3 style="margin:0; font-weight:800; font-size:1.125rem; color:var(--clr-text);">
            <?= htmlspecialchars($b['class_name']) ?><?= $b['section'] ? " ({$b['section']})" : '' ?>
          </h3>
          <p class="text-muted" style="font-size:13px; margin:0.25rem 0 0;">
            <?= htmlspecialchars($b['subject_name']) ?>
            <?php if (($sameNameCount[$b['class_name'] . '|' . $b['section'] . '|' . $b['subject_name']] ?? 0) > 1): ?>
              <span class="score-card-tag" title="This class has more than one <?= htmlspecialchars($b['subject_name']) ?>"><?= htmlspecialchars($b['subject_level_name'] ?? '') ?> version</span>
            <?php endif; ?>
          </p>
          <?php if (Session::role() === 'admin'): ?>
            <?php if (!empty($b['teacher_id'])): ?>
              <p class="score-card-teacher">Teacher: <strong><?= htmlspecialchars($b['teacher_name'] ?? '') ?></strong></p>
            <?php else: ?>
              <p class="score-card-teacher is-missing">
                No teacher assigned ·
                <a href="<?= $base ?>/admin/teachers#no-teacher">Assign or remove</a>
              </p>
            <?php endif; ?>
          <?php endif; ?>
        </div>

        <div style="padding:1.25rem; flex:1;">
          <div class="mb-4">
            <div class="flex justify-between items-center mb-2 text-xs font-bold">
              <span>SBA Components</span>
              <span style="color:<?= $sbaPercent >= 100 ? 'var(--clr-success)' : 'var(--clr-text)' ?>;"><?= $sbaPercent ?>%</span>
            </div>
            <div style="height:6px; background:var(--clr-border); border-radius:10px; overflow:hidden;">
              <div style="height:100%; width:<?= $sbaPercent ?>%; background:var(--clr-primary); border-radius:10px; transition:width 0.5s ease;"></div>
            </div>
            <p class="score-progress-note">
              <?= $sbaDone ?> of <?= $totalSt ?> students have all 4 components
              <?php if ($sbaPartly > 0): ?>
                · <span class="score-progress-warn"><?= $sbaPartly ?> partly entered</span>
              <?php endif; ?>
            </p>
          </div>

          <div>
            <div class="flex justify-between items-center mb-2 text-xs font-bold">
              <span>End of Term Exam</span>
              <span style="color:<?= $examPercent >= 100 ? 'var(--clr-success)' : 'var(--clr-text)' ?>;"><?= $examPercent ?>%</span>
            </div>
            <div style="height:6px; background:var(--clr-border); border-radius:10px; overflow:hidden;">
              <div style="height:100%; width:<?= $examPercent ?>%; background:var(--clr-primary-300); border-radius:10px; transition:width 0.5s ease;"></div>
            </div>
            <p class="score-progress-note"><?= $examDone ?> of <?= $totalSt ?> students have an exam score</p>
          </div>
        </div>

        <div style="padding:1rem 1.25rem; border-top:1px solid var(--clr-border); background:var(--clr-surface-2);">
          <?php if ($b['is_locked']): ?>
            <div class="flex items-center gap-2 text-muted" style="font-size:11px; font-weight:800;">
               <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="14" height="14"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
               LOCKED BY ADMIN
            </div>
          <?php else: ?>
            <div style="display:flex; gap:8px; align-items:center;">
              <a href="<?= $base ?>/teacher/scores?id=<?= $b['class_subject_id'] ?>" 
                 class="btn <?= $isComplete ? 'btn-outline' : 'btn-primary' ?> btn-sm" 
                 style="flex:1; justify-content:center; font-size:12px;">
                 <?= $isComplete ? 'View / Edit Scores' : 'Enter Scores' ?>
              </a>
              <!-- Print Class List shortcut -->
              <a href="<?= $base ?>/teacher/export-scores?id=<?= $b['class_subject_id'] ?>&format=pdf"
                 target="_blank"
                 title="Print class list for <?= htmlspecialchars($b['subject_name']) ?>"
                 style="display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px; border-radius:8px; background:#f5f3ff; border:1.5px solid #ede9fe; color:#6d28d9; flex-shrink:0; transition:background 0.15s;"
                 onmouseover="this.style.background='#ede9fe'" onmouseout="this.style.background='#f5f3ff'">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" width="15" height="15">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
              </a>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

<?php endif; ?>

<!-- ── Custom Styles for Grid ─────────────────────────────────── -->
<style>
/* Plain-language count under each progress bar on the subject cards */
.score-progress-note { margin:.45rem 0 0; font-size:12px; line-height:1.4; color:var(--clr-text-muted); }
.score-progress-warn { color:#b45309; font-weight:600; }
.score-card-tag { display:inline-block; margin-left:.35rem; padding:1px 8px; border-radius:9999px; background:var(--clr-warning-bg); color:#92400e; font-size:11px; font-weight:700; vertical-align:1px; }
.score-card-teacher { margin:.5rem 0 0; font-size:12.5px; color:var(--clr-text-muted); }
.score-card-teacher strong { color:var(--clr-text); font-weight:700; }
.score-card-teacher.is-missing { color:#b45309; font-weight:700; }
.score-card-teacher.is-missing a { color:var(--clr-primary-700); text-decoration:underline; }

/* Name sort toggle: a clear text label and a finger-sized target */
.sort-names-btn { min-width:44px; min-height:32px; padding:0 8px; border:1px solid var(--clr-border); border-radius:8px;
  background:var(--clr-surface); color:var(--clr-primary); font-size:11px; font-weight:800; cursor:pointer; }
.sort-names-btn:hover { background:var(--clr-primary-50, #f5f3ff); }

.table-sba input.score-input {
  width: 100%;
  display: block;
  padding: 0.75rem 0.25rem;
  border: 1.5px solid #cbd5e1 !important; /* Explicit light blue-gray border */
  border-radius: 6px;
  background-color: #ffffff !important;   /* Force white background */
  text-align: center;
  font-weight: 700;
  font-size: 15px;
  font-family: inherit;
  color: #000000 !important;              /* Force black text */
  margin: 4px auto;
  max-width: 80px;
  transition: border-color 0.2s, box-shadow 0.2s;
}
.table-sba input.score-input:focus {
  outline: none !important;
  border-color: var(--clr-primary, #9633cc) !important;
  box-shadow: 0 0 0 3px rgba(150, 51, 204, 0.2) !important;
  background-color: #ffffff !important;
}
.table-sba input.score-input::-webkit-inner-spin-button,
.table-sba input.score-input::-webkit-outer-spin-button {
  -webkit-appearance: none;
  margin: 0;
}
.score-row td {
  border-bottom: 1px solid var(--clr-border);
}
.score-row.saving {
  background: rgba(var(--clr-primary-rgb), 0.05);
}
.score-row.error {
  background: rgba(var(--clr-danger-rgb), 0.05);
}
/* Active Row Highlight (HCI) */
.score-row.active-row td {
  background-color: #f5f3ff !important; /* Subtle purple tint */
  transition: background-color 0.15s ease;
}
.alert-float {
  position: fixed;
  bottom: 2rem;
  right: 2rem;
  z-index: 1000;
}
/* Fired for ~1 second when the user enters a value above the max */
@keyframes shake-red {
  0%,100% { outline-color: var(--clr-danger); transform: translateX(0); }
  25%      { transform: translateX(-3px); }
  75%      { transform: translateX(3px); }
}
.table-sba input.score-input.input-over-limit {
  outline: 2px solid var(--clr-danger) !important;
  background: rgba(var(--clr-danger-rgb), 0.08) !important;
  animation: shake-red 0.4s ease;
}

/* Contextual Tooltip Bubble (HCI) */
.input-error-bubble {
  position: absolute;
  background: var(--clr-danger);
  color: white;
  padding: 4px 8px;
  border-radius: 4px;
  font-size: 10px;
  font-weight: 800;
  white-space: nowrap;
  pointer-events: none;
  z-index: 1000;
  box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
  transform: translateY(-8px);
  animation: float-up 0.2s ease-out;
}
.input-error-bubble::after {
  content: '';
  position: absolute;
  bottom: -4px;
  left: 50%;
  transform: translateX(-50%);
  border-left: 5px solid transparent;
  border-right: 5px solid transparent;
  border-top: 5px solid var(--clr-danger);
}
@keyframes float-up {
  from { opacity: 0; transform: translateY(0); }
  to { opacity: 1; transform: translateY(-8px); }
}

/* ── Missing Score Highlight ── */
.table-sba input.score-input.input-missing {
  outline: 2px solid #f59e0b !important;
  background: rgba(245, 158, 11, 0.10) !important;
}

/* ── Floating Missing Bar ── */
#missing-bar {
  position: fixed;
  bottom: 28px;
  left: 50%;
  transform: translateX(-50%) translateY(16px);
  display: flex;
  align-items: center;
  gap: 0;
  background: #1e293b;
  color: #fff;
  border-radius: 999px;
  box-shadow: 0 4px 20px rgba(0,0,0,0.22);
  font-size: 12px;
  font-weight: 700;
  opacity: 0;
  pointer-events: none;
  transition: opacity 0.2s ease, transform 0.2s ease;
  z-index: 9999;
  white-space: nowrap;
}
#missing-bar.visible {
  opacity: 1;
  pointer-events: auto;
  transform: translateX(-50%) translateY(0);
}
#missing-bar .mb-label  { padding: 9px 16px; color: #fbbf24; }
#missing-bar .mb-div    { width: 1px; height: 18px; background: rgba(255,255,255,0.12); }
#missing-bar .mb-btn    { padding: 9px 14px; cursor: pointer; border: none; background: transparent; color: #fff; font-size: 12px; font-weight: 700; transition: background 0.12s; }
#missing-bar .mb-btn:hover { background: rgba(255,255,255,0.1); }
#missing-bar .mb-btn:first-of-type { border-radius: 999px 0 0 999px; }
#missing-bar .mb-close  { padding: 9px 14px 9px 10px; cursor: pointer; border: none; background: transparent; color: #94a3b8; font-size: 15px; font-weight: 900; border-radius: 0 999px 999px 0; transition: color 0.12s; }
#missing-bar .mb-close:hover { color: #fff; }
</style>

<!-- ── Grid Logic (JS) ────────────────────────────────────────── -->
<script>
const CONFIG = {
  classSubjectId: <?= isset($classSub['id']) ? (int)$classSub['id'] : 0 ?>,
  termId: <?= isset($classSub['term_id']) ? (int)$classSub['term_id'] : 0 ?>,
  base: '<?= $base ?>',
  csrf: '<?= CSRF::token() ?>'
};

document.addEventListener('DOMContentLoaded', () => {
  const inputs = document.querySelectorAll('.score-input');
  const indicator = document.getElementById('save-indicator');
  
  let saveQueue = 0;

  function updateIndicator(status, message) {
    if (status === 'saving') {
      indicator.style.color = 'var(--clr-primary)';
      indicator.style.background = 'rgba(var(--clr-primary-rgb), 0.1)';
      indicator.innerHTML = `<svg class="animate-spin" viewBox="0 0 24 24" fill="none" width="14" height="14" style="border:2px solid currentColor; border-top-color:transparent; border-radius:50%;"></svg> Saving...`;
    } else if (status === 'saved') {
      indicator.style.color = 'var(--clr-success)';
      indicator.style.background = 'rgba(22, 163, 74, 0.1)';
      indicator.innerHTML = `✓ All changes saved`;
      setTimeout(() => { if(saveQueue === 0) indicator.style.opacity = '0.5'; }, 2000);
    } else if (status === 'error') {
      indicator.style.color = 'var(--clr-danger)';
      indicator.style.background = 'rgba(var(--clr-danger-rgb), 0.1)';
      indicator.innerHTML = `⚠ Error: ${message}`;
      indicator.style.opacity = '1';
    }
  }

  // Optimistic Calculation on Input
  // Sorting Logic
  const sortBtn = document.getElementById('sort-names');
  let sortOrder = 'asc';

  if (sortBtn) {
    sortBtn.addEventListener('click', () => {
      const tbody = document.querySelector('.table-sba tbody');
      const rows = Array.from(tbody.querySelectorAll('.score-row'));
      
      sortOrder = sortOrder === 'asc' ? 'desc' : 'asc';
      
      rows.sort((a, b) => {
        const nameA = a.querySelector('.student-name').textContent.toLowerCase().trim();
        const nameB = b.querySelector('.student-name').textContent.toLowerCase().trim();
        return sortOrder === 'asc' ? nameA.localeCompare(nameB) : nameB.localeCompare(nameA);
      });

      rows.forEach((row, idx) => {
        const indexEl = row.querySelector('.row-index');
        if (indexEl) indexEl.textContent = idx + 1;
        tbody.appendChild(row);
      });

      // Font Awesome is not loaded anywhere: show the order as text instead of an icon
      sortBtn.textContent = sortOrder === 'asc' ? 'A–Z' : 'Z–A';
      sortBtn.setAttribute('aria-label', sortOrder === 'asc'
        ? 'Names sorted A to Z. Tap to sort Z to A.'
        : 'Names sorted Z to A. Tap to sort A to Z.');
    });
  }

  // Optimistic Calculation on Input
  const calculateRow = (row) => {
    const sbaFields = ['class_test', 'group_work', 'project', 'individual_test'];
    let subTotal = 0;
    
    sbaFields.forEach(f => {
      const input = row.querySelector(`[data-field="${f}"]`);
      if (input) {
        const val = parseFloat(input.value) || 0;
        subTotal += val;
      }
    });

    const scaledSba = Math.round((subTotal / 60) * 50);
    const rawExamInput = row.querySelector('[data-field="raw_score"]');
    const rawExam = rawExamInput ? (parseFloat(rawExamInput.value) || 0) : 0;
    const scaledExam = Math.round((rawExam / 100) * 50);
    const finalTotal = Math.round(scaledSba + scaledExam);

    const subTotalEl = row.querySelector('.sub-total');
    if (subTotalEl) subTotalEl.textContent = subTotal % 1 === 0 ? subTotal : subTotal.toFixed(1);
    
    const scaledSbaEl = row.querySelector('.scaled-sba');
    if (scaledSbaEl) scaledSbaEl.textContent = scaledSba;
    
    const scaledExamEl = row.querySelector('.scaled-exam');
    if (scaledExamEl) scaledExamEl.textContent = scaledExam;
    
    const overallEl = row.querySelector('.overall-total');
    if (overallEl) overallEl.textContent = finalTotal;
  };

  // Dropdown Management (HCI: closes on click-outside)
  const previewBtn = document.getElementById('preview-btn');
  const previewDropdown = document.getElementById('preview-dropdown');

  if (previewBtn && previewDropdown) {
    previewBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      previewDropdown.classList.toggle('hidden');
    });

    document.addEventListener('click', (e) => {
      if (!previewDropdown.classList.contains('hidden') && !previewDropdown.contains(e.target) && e.target !== previewBtn) {
        previewDropdown.classList.add('hidden');
      }
    });
  }

  // Export Dropdown (same click-outside pattern)
  const exportBtn = document.getElementById('export-btn');
  const exportDd  = document.getElementById('export-dd');

  if (exportBtn && exportDd) {
    exportBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      exportDd.classList.toggle('hidden');
      // Close the preview dropdown if open
      previewDropdown?.classList.add('hidden');
    });

    document.addEventListener('click', (e) => {
      if (!exportDd.classList.contains('hidden') && !exportDd.contains(e.target) && e.target !== exportBtn) {
        exportDd.classList.add('hidden');
      }
    });
  }

  // HCI Tooltip Helper
  function showInputError(el, message) {
    // Remove existing bubble if any
    const existing = el.parentElement.querySelector('.input-error-bubble');
    if (existing) existing.remove();

    const bubble = document.createElement('div');
    bubble.className = 'input-error-bubble';
    bubble.textContent = message;
    
    // Position it above the input
    el.parentElement.style.position = 'relative'; 
    el.parentElement.appendChild(bubble);
    
    bubble.style.left = '50%';
    bubble.style.marginLeft = `-${bubble.offsetWidth / 2}px`;
    bubble.style.top = '-20px';

    setTimeout(() => {
      bubble.style.transition = 'opacity 0.3s ease';
      bubble.style.opacity = '0';
      setTimeout(() => bubble.remove(), 300);
    }, 2200);
  }

  inputs.forEach(input => {
    // Immediate feedback + max-value enforcement
    input.addEventListener('input', (e) => {
      const el = e.target;
      const max = parseFloat(el.max);
      const min = parseFloat(el.min) || 0;
      
      // 1. Block decimals immediately
      if (el.value.includes('.')) {
        showInputError(el, "No decimal allowed");
        el.value = el.value.replace(/\./g, '');
      }

      // 2. Prevent leading zeros (e.g., "03" -> "3")
      if (el.value.length > 1 && el.value.startsWith('0')) {
        el.value = el.value.replace(/^0+/, '');
      }

      let val = parseFloat(el.value);

      if (!isNaN(val)) {
        if (val > max) {
          showInputError(el, `Max value is ${max}`);
          el.value = ''; // Reset for safety
          el.classList.add('input-over-limit');
          setTimeout(() => el.classList.remove('input-over-limit'), 1000);
        } else if (val < min) {
          showInputError(el, `Min value is ${min}`);
          el.value = '';
        } else {
          el.classList.remove('input-over-limit');
          el.title = '';
        }
      }
      calculateRow(e.target.closest('.score-row'));
    });

    input.addEventListener('change', async (e) => {
      const field = e.target.dataset.field;
      const value = e.target.value;
      const row = e.target.closest('.score-row');
      const studentId = row.dataset.studentId;

      saveQueue++;
      updateIndicator('saving');
      row.classList.add('saving');
      row.classList.remove('error');

      try {
        const formData = new FormData();
        formData.append('student_id', studentId);
        formData.append('class_subject_id', CONFIG.classSubjectId);
        formData.append('term_id', CONFIG.termId);
        formData.append('field', field);
        formData.append('value', value);
        formData.append('_csrf_token', CONFIG.csrf);

        const response = await fetch(`${CONFIG.base}/teacher/scores`, {
          method: 'POST',
          body: formData,
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });

        if (!response.ok) {
           throw new Error(`Server ${response.status}`);
        }

        const result = await response.json();
        saveQueue--;

        if (result.success) {
          row.classList.remove('saving');
          if (saveQueue === 0) updateIndicator('saved');
        } else {
          row.classList.remove('saving');
          row.classList.add('error');
          updateIndicator('error', result.message || 'Validation failed');
        }
      } catch (err) {
        saveQueue--;
        console.error('Save error:', err);
        row.classList.remove('saving');
        row.classList.add('error');
        updateIndicator('error', err.message || 'Connection lost');
      }
    });

    // Highlight Active Row (HCI)
    input.addEventListener('focus', (e) => {
      const row = e.target.closest('.score-row');
      if (row) row.classList.add('active-row');
    });
    input.addEventListener('blur', (e) => {
      const row = e.target.closest('.score-row');
      if (row) row.classList.remove('active-row');
    });

    // Keyboard Navigation
    input.addEventListener('keydown', (e) => {
      const idx = Array.from(inputs).indexOf(input);
      const rowCount = <?= isset($studentList) ? count($studentList) : 0 ?>;
      const colCount = 5; // fields: class_test, group_work, project, indiv_test, raw_score

      if (e.key === 'Enter' || e.key === 'ArrowDown') {
        e.preventDefault();
        const next = inputs[idx + colCount];
        if (next) next.focus();
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        const prev = inputs[idx - colCount];
        if (prev) prev.focus();
      } else if (e.key === 'ArrowRight' && (input.selectionEnd === input.value.length || input.value === '')) {
        const next = inputs[idx + 1];
        if (next) next.focus();
      } else if (e.key === 'ArrowLeft' && (input.selectionStart === 0 || input.value === '')) {
        const prev = inputs[idx - 1];
        if (prev) prev.focus();
      }
    });
  });

  function updateCalculations(row) {
    calculateRow(row);
  }

  // ── Missing Score Checker (minimal floating bar) ────────────────
  const ALL_FIELDS = ['class_test', 'group_work', 'project', 'individual_test', 'raw_score'];
  let missingInputs = [];   // flat list of empty <input> elements
  let missingCursor = 0;    // which one we're currently on

  // Build the bar once
  const bar = document.createElement('div');
  bar.id = 'missing-bar';
  bar.innerHTML = `
    <span class="mb-label" id="mb-count"></span>
    <span class="mb-div"></span>
    <button class="mb-btn" onclick="missingNav(-1)">&#8592; Prev</button>
    <span class="mb-div"></span>
    <button class="mb-btn" onclick="missingNav(1)">Next &#8594;</button>
    <button class="mb-close" onclick="clearMissingCheck()" title="Clear">&#215;</button>
  `;
  document.body.appendChild(bar);

  window.runMissingCheck = function () {
    // Clear previous state
    document.querySelectorAll('.score-input.input-missing').forEach(el => el.classList.remove('input-missing'));
    missingInputs = [];
    missingCursor = 0;

    document.querySelectorAll('.score-row').forEach(row => {
      ALL_FIELDS.forEach(field => {
        const inp = row.querySelector(`[data-field="${field}"]`);
        if (inp && inp.value.trim() === '') {
          inp.classList.add('input-missing');
          missingInputs.push(inp);
        }
      });
    });

    if (missingInputs.length === 0) {
      // All good — brief green toast via the existing save indicator
      const ind = document.getElementById('save-indicator');
      ind.style.color = 'var(--clr-success)';
      ind.style.background = 'rgba(22,163,74,0.1)';
      ind.style.opacity = '1';
      ind.innerHTML = '&#10003; All scores are complete';
      setTimeout(() => { ind.style.opacity = '0.5'; }, 3000);
      bar.classList.remove('visible');
      return;
    }

    // Jump to first missing cell
    focusMissing(0);
    updateBar();
    bar.classList.add('visible');
  };

  function focusMissing(idx) {
    missingCursor = Math.max(0, Math.min(idx, missingInputs.length - 1));
    const el = missingInputs[missingCursor];
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    el.focus();
  }

  function updateBar() {
    document.getElementById('mb-count').textContent =
      `${missingInputs.length} missing  (${missingCursor + 1}/${missingInputs.length})`;
  }

  window.missingNav = function(dir) {
    focusMissing(missingCursor + dir);
    updateBar();
  };

  window.clearMissingCheck = function() {
    document.querySelectorAll('.score-input.input-missing').forEach(el => el.classList.remove('input-missing'));
    missingInputs = [];
    bar.classList.remove('visible');
  };

  // When a missing cell gets a value, remove highlight and update count
  document.querySelectorAll('.score-input').forEach(inp => {
    inp.addEventListener('input', () => {
      if (inp.value.trim() !== '' && inp.classList.contains('input-missing')) {
        inp.classList.remove('input-missing');
        missingInputs = missingInputs.filter(el => el !== inp);
        if (missingInputs.length === 0) {
          bar.classList.remove('visible');
        } else {
          missingCursor = Math.min(missingCursor, missingInputs.length - 1);
          updateBar();
        }
      }
    });
  });

});
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>
