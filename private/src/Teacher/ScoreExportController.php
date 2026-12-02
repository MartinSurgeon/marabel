<?php
/**
 * Score Export Controller
 * Uaddara Basic School — SBA Management System
 *
 * Routes:
 *   GET /teacher/export-scores?id=<csId>&format=pdf             → Simplified portrait print (default)
 *   GET /teacher/export-scores?id=<csId>&format=pdf&layout=full → Full landscape SBA sheet
 *   GET /teacher/export-scores?id=all&format=pdf                → Bulk print all assigned subjects
 *   GET /teacher/export-scores?id=<csId>&format=csv             → CSV download
 *   GET /teacher/export-scores?id=<csId>&format=excel           → Excel workbook (.xlsx) download
 *
 * Access: admin (all classes) | teacher (own assigned class/subject only)
 */

require_once PRIVATE_PATH . '/src/Helpers/DB.php';
require_once PRIVATE_PATH . '/src/Helpers/Session.php';

class ScoreExportController {

    public function handle(): void {
        Session::requireRole('teacher', 'admin');

        $idParam = trim($_GET['id'] ?? '');
        $format  = strtolower(trim($_GET['format'] ?? 'pdf'));
        $layout  = strtolower(trim($_GET['layout'] ?? 'simplified'));

        // ── Bulk print: id=all ─────────────────────────────────────────
        if ($idParam === 'all') {
            if ($format !== 'pdf') {
                $this->abort('Bulk export is only available as a printable class list. Please export subjects individually for CSV/Excel.');
            }
            $this->streamBulkPdf($layout);
            return; // unreachable but safe
        }

        // ── Single subject ─────────────────────────────────────────────
        $csId = (int)$idParam;
        if (!$csId) {
            $this->abort('No class/subject selected.');
        }

        $cs = $this->getClassSubjectOrAbort($csId);
        [$students, $sbaMap, $examMap] = $this->fetchScores($cs);

        match ($format) {
            'csv'   => $this->streamCsv($cs, $students, $sbaMap, $examMap),
            'excel' => $this->streamExcel($cs, $students, $sbaMap, $examMap),
            default => $this->streamPdf($cs, $students, $sbaMap, $examMap, $layout),
        };
    }

    // ── Data Retrieval ─────────────────────────────────────────────

    private function getClassSubjectOrAbort(int $csId): array {
        $cs = DB::queryOne(
            "SELECT cs.id, cs.class_id, cs.term_id, cs.teacher_id,
                    c.class_name, c.section,
                    s.subject_name,
                    t.term_number, t.name as term_name,
                    ay.year_name
             FROM class_subjects cs
             JOIN classes c   ON c.id  = cs.class_id
             JOIN subjects s  ON s.id  = cs.subject_id
             JOIN terms t     ON t.id  = cs.term_id
             JOIN academic_years ay ON ay.id = t.academic_year_id
             WHERE cs.id = ?",
            [$csId]
        );

        if (!$cs) {
            $this->abort('Class/subject assignment not found.');
        }

        // Teachers may only access their own assignments
        if (Session::role() === 'teacher' && $cs['teacher_id'] != Session::userId()) {
            $this->abort('You are not assigned to this class/subject.');
        }

        return $cs;
    }

    private function fetchScores(array $cs): array {
        $students = DB::query(
            "SELECT id, student_id_number, full_name, gender
             FROM students
             WHERE current_class_id = ? AND status = 'active'
             ORDER BY gender ASC, surname ASC, full_name ASC",
            [$cs['class_id']]
        );

        $sbaRows = DB::query(
            "SELECT student_id, class_test, group_work, project, individual_test, sub_total, class_score
             FROM sba_component_scores
             WHERE class_subject_id = ? AND term_id = ?",
            [$cs['id'], $cs['term_id']]
        );
        $sbaMap = array_column($sbaRows, null, 'student_id');

        $examRows = DB::query(
            "SELECT student_id, raw_score, exam_score
             FROM exam_scores
             WHERE class_subject_id = ? AND term_id = ?",
            [$cs['id'], $cs['term_id']]
        );
        $examMap = array_column($examRows, null, 'student_id');

        return [$students, $sbaMap, $examMap];
    }

    /**
     * Fetch all assignments for the current teacher (or all for admin) in the active term.
     */
    private function fetchAllAssignments(): array {
        $term = DB::queryOne(
            "SELECT t.id, t.name as term_name, t.term_number, ay.year_name
             FROM terms t
             JOIN academic_years ay ON ay.id = t.academic_year_id
             WHERE t.is_active = 1 LIMIT 1"
        );

        if (!$term) return [];

        $isAdmin   = (Session::role() === 'admin');
        $teacherId = Session::userId();

        $where  = $isAdmin ? "cs.term_id = ?" : "cs.teacher_id = ? AND cs.term_id = ?";
        $params = $isAdmin ? [$term['id']] : [$teacherId, $term['id']];

        $rows = DB::query(
            "SELECT cs.id, cs.class_id, cs.term_id, cs.teacher_id,
                    c.class_name, c.section,
                    s.subject_name,
                    t.term_number, t.name as term_name,
                    ay.year_name
             FROM class_subjects cs
             JOIN classes c   ON c.id  = cs.class_id
             JOIN subjects s  ON s.id  = cs.subject_id
             JOIN terms t     ON t.id  = cs.term_id
             JOIN academic_years ay ON ay.id = t.academic_year_id
             WHERE {$where}
             ORDER BY c.class_name ASC, s.sort_order ASC",
            $params
        );

        return $rows;
    }

    // ── Helpers ────────────────────────────────────────────────────

    /** Build a clean filename base (no illegal chars, no double spaces). */
    private function buildFilename(array $cs, string $ext): string {
        $class   = $cs['class_name'] . ($cs['section'] ? " {$cs['section']}" : '');
        $subject = $cs['subject_name'];
        $term    = "Term {$cs['term_number']}";
        $date    = date('Ymd');

        $raw = "{$class} {$subject} {$term} Scores {$date}.{$ext}";
        $raw = preg_replace('#\s+#', ' ', trim($raw));
        $raw = preg_replace('#[\\\\/:*?"<>|]#', '', $raw);

        return $raw ?? '';
    }

    /** Format a score value safely: returns '' when null. */
    private function fmt(mixed $val): string {
        if ($val === null || $val === '') return '';
        $f = (float)$val;
        return ($f == (int)$f) ? (string)(int)$f : number_format($f, 2);
    }

    private function abort(string $msg): never {
        $base = defined('APP_BASE') ? APP_BASE : '';
        Session::flash('error', $msg);
        header("Location: {$base}/teacher/scores");
        exit;
    }

    // ── Shared Print Header ────────────────────────────────────────

    private function buildPrintStyles(string $layout): string {
        $pageSize = ($layout === 'full') ? 'A4 landscape' : 'A4 portrait';
        return <<<CSS
        body  { font-family: Arial, sans-serif; font-size: 9pt; margin: 20px; }
        h2    { font-size: 15pt; margin: 0 0 4px; font-weight: 900; }
        p     { font-size: 9pt; margin: 2px 0; }
        .meta-primary { font-size: 12pt; margin: 3px 0; line-height: 1.35; color: #111; }
        .meta-secondary { font-size: 8.5pt; color: #555; margin: 2px 0 6px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #000; padding: 4px 6px; text-align: center; font-size: 8.5pt; }
        th    { background: #f0f0f0; font-weight: bold; }
        td.name-cell { text-align: left; }
        tr:nth-child(even) td { background: #fafafa; }
        .no-print { display: block; }
        @media print {
          .no-print { display: none !important; }
          .page-break { page-break-after: always; }
          @page { size: {$pageSize}; margin: 10mm; }
        }
CSS;
    }

    private function buildPrintHeader(array $cs): string {
        $schoolName = htmlspecialchars(\Config::get('school_name', 'Uaddara Basic School'));
        $class      = htmlspecialchars($cs['class_name'] . ($cs['section'] ? " ({$cs['section']})" : ''));
        $subject    = htmlspecialchars($cs['subject_name']);
        $term       = htmlspecialchars($cs['term_name']);
        $year       = htmlspecialchars($cs['year_name']);
        $generated  = date('d M Y, g:i A');
        return <<<HTML
<h2>{$schoolName}</h2>
<p class="meta-primary"><strong>Class:</strong> {$class} &nbsp;&nbsp;&nbsp;&nbsp; <strong>Subject:</strong> {$subject}</p>
<p class="meta-primary"><strong>Term:</strong> {$term} &nbsp;&nbsp;&nbsp;&nbsp; <strong>Academic Year:</strong> {$year}</p>
<p class="meta-secondary"><strong>Generated:</strong> {$generated}</p>
HTML;
    }

    // ── Simplified Portrait Table ──────────────────────────────────

    /**
     * Builds the simplified table HTML (portrait): Name/ID, Class Test, Group Work, Project, Indiv. Assignment, Exam.
     */
    private function buildSimplifiedTable(array $students, array $sbaMap, array $examMap): string {
        $v = fn($x) => $x !== null && $x !== '' ? $this->fmt($x) : '';

        $rows = '';
        foreach ($students as $i => $s) {
            $sid  = $s['id'];
            $sba  = $sbaMap[$sid]  ?? [];
            $exam = $examMap[$sid] ?? [];
            $rows .= '<tr>';
            $rows .= '<td>' . ($i + 1) . '</td>';
            $rows .= '<td class="name-cell"><strong>' . htmlspecialchars($s['full_name']) . '</strong><br><small style="color:#555;">' . htmlspecialchars($s['student_id_number']) . '</small></td>';
            $rows .= '<td>' . $v($sba['class_test']      ?? null) . '</td>';
            $rows .= '<td>' . $v($sba['group_work']       ?? null) . '</td>';
            $rows .= '<td>' . $v($sba['project']          ?? null) . '</td>';
            $rows .= '<td>' . $v($sba['individual_test']  ?? null) . '</td>';
            $rows .= '<td>' . $v($exam['raw_score']       ?? null) . '</td>';
            $rows .= '</tr>' . "\n";
        }

        $total = count($students);
        return <<<HTML
<p style="margin-top:8px; font-size:8.5pt;"><strong>Total Students:</strong> {$total}</p>
<table>
  <thead>
    <tr>
      <th style="width:30px;">#</th>
      <th style="text-align:left; width:200px;">Student Name &amp; ID</th>
      <th>Class Test<br><small>(max 15)</small></th>
      <th>Group Work<br><small>(max 15)</small></th>
      <th>Project Work<br><small>(max 15)</small></th>
      <th>Indiv. Assignment<br><small>(max 15)</small></th>
      <th>Exam Score<br><small>(max 100)</small></th>
    </tr>
  </thead>
  <tbody>
    {$rows}
  </tbody>
</table>
HTML;
    }

    // ── Full Landscape Table ───────────────────────────────────────

    private function buildFullTable(array $students, array $sbaMap, array $examMap): string {
        $v = fn($x) => $x !== null && $x !== '' ? $this->fmt($x) : '';

        $rows = '';
        foreach ($students as $i => $s) {
            $sid        = $s['id'];
            $sba        = $sbaMap[$sid]  ?? [];
            $exam       = $examMap[$sid] ?? [];
            $classScore = $sba['class_score']  ?? null;
            $examScore  = $exam['exam_score']   ?? null;
            $overall    = ($classScore !== null || $examScore !== null)
                ? (int)round((float)$classScore + (float)$examScore, 0) : '';

            $rows .= '<tr>';
            $rows .= '<td>' . ($i + 1) . '</td>';
            $rows .= '<td class="name-cell">' . htmlspecialchars($s['full_name']) . '<br><small>' . htmlspecialchars($s['student_id_number']) . '</small></td>';
            $rows .= '<td>' . htmlspecialchars($s['gender'] ?? '') . '</td>';
            $rows .= '<td>' . $v($sba['class_test']      ?? null) . '</td>';
            $rows .= '<td>' . $v($sba['group_work']       ?? null) . '</td>';
            $rows .= '<td>' . $v($sba['project']          ?? null) . '</td>';
            $rows .= '<td>' . $v($sba['individual_test']  ?? null) . '</td>';
            $rows .= '<td>' . $v($sba['sub_total']        ?? null) . '</td>';
            $rows .= '<td>' . $v($classScore)                      . '</td>';
            $rows .= '<td>' . $v($exam['raw_score']       ?? null) . '</td>';
            $rows .= '<td>' . $v($examScore)                       . '</td>';
            $rows .= '<td>' . ($overall !== '' ? $overall : '')    . '</td>';
            $rows .= '</tr>' . "\n";
        }

        $total = count($students);
        return <<<HTML
<p style="margin-top:8px; font-size:8.5pt;"><strong>Total Students:</strong> {$total}</p>
<table>
  <thead>
    <tr>
      <th rowspan="2">#</th>
      <th rowspan="2" style="text-align:left;">Student Name</th>
      <th rowspan="2">Sex</th>
      <th colspan="4">SBA Components (max 15 each)</th>
      <th colspan="2">SBA</th>
      <th colspan="2">Exam</th>
      <th rowspan="2">Total (100)</th>
    </tr>
    <tr>
      <th>Class Test</th>
      <th>Group Work</th>
      <th>Project</th>
      <th>Indiv. Test</th>
      <th>/60</th>
      <th>50%</th>
      <th>/100</th>
      <th>50%</th>
    </tr>
  </thead>
  <tbody>
    {$rows}
  </tbody>
</table>
HTML;
    }

    // ── PDF (single subject) ───────────────────────────────────────

    private function streamPdf(array $cs, array $students, array $sbaMap, array $examMap, string $layout): never {
        $subject   = htmlspecialchars($cs['subject_name']);
        $class     = htmlspecialchars($cs['class_name'] . ($cs['section'] ? " ({$cs['section']})" : ''));
        $styles    = $this->buildPrintStyles($layout);
        $metaBlock = $this->buildPrintHeader($cs);
        $tableHtml = ($layout === 'full')
            ? $this->buildFullTable($students, $sbaMap, $examMap)
            : $this->buildSimplifiedTable($students, $sbaMap, $examMap);

        $layoutLabel = ($layout === 'full') ? 'Full Score Sheet' : 'Class List';

        header('Content-Type: text/html; charset=UTF-8');
        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>{$subject} — {$class} {$layoutLabel}</title>
  <style>{$styles}</style>
</head>
<body>

<div class="no-print" style="margin-bottom:14px;">
  <button onclick="window.print()" style="padding:8px 18px; font-size:12px; cursor:pointer; background:#6d28d9; color:white; border:none; border-radius:6px; font-weight:700;">🖨 Print / Save PDF</button>
  <button onclick="window.close()" style="padding:8px 18px; font-size:12px; cursor:pointer; margin-left:8px; border:1px solid #ccc; border-radius:6px;">Close</button>
</div>

{$metaBlock}
{$tableHtml}

<script>
  window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });
</script>
</body>
</html>
HTML;
        exit;
    }

    // ── Bulk PDF (all assigned subjects) ──────────────────────────

    private function streamBulkPdf(string $layout): never {
        $assignments = $this->fetchAllAssignments();

        if (empty($assignments)) {
            $this->abort('No subject assignments found for the current active term.');
        }

        $styles    = $this->buildPrintStyles($layout);
        $layoutLabel = ($layout === 'full') ? 'Full Score Sheets' : 'Class Lists';
        $schoolName  = htmlspecialchars(\Config::get('school_name', 'Uaddara Basic School'));
        $generated   = date('d M Y, g:i A');

        $bodyParts = [];

        foreach ($assignments as $cs) {
            [$students, $sbaMap, $examMap] = $this->fetchScores($cs);

            $metaBlock = $this->buildPrintHeader($cs);
            $tableHtml = ($layout === 'full')
                ? $this->buildFullTable($students, $sbaMap, $examMap)
                : $this->buildSimplifiedTable($students, $sbaMap, $examMap);

            $bodyParts[] = "<div class=\"subject-block\">{$metaBlock}{$tableHtml}</div>";
        }

        $count    = count($bodyParts);
        $bodyHtml = '';
        foreach ($bodyParts as $idx => $part) {
            $bodyHtml .= $part;
            if ($idx < $count - 1) {
                // Page break between subjects — visible on screen as a divider
                $bodyHtml .= '<div class="page-break" style="border-top:3px dashed #bbb; margin:24px 0;"></div>';
            }
        }

        header('Content-Type: text/html; charset=UTF-8');
        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>{$schoolName} — All {$layoutLabel}</title>
  <style>{$styles}</style>
</head>
<body>

<div class="no-print" style="margin-bottom:14px; padding:12px; background:#f5f3ff; border-radius:8px; display:flex; align-items:center; gap:12px;">
  <div>
    <strong style="font-size:13px; color:#6d28d9;">Bulk Class List Print</strong>
    <span style="font-size:11px; color:#555; margin-left:8px;">{$count} subject(s) · Generated {$generated}</span>
  </div>
  <button onclick="window.print()" style="padding:8px 18px; font-size:12px; cursor:pointer; background:#6d28d9; color:white; border:none; border-radius:6px; font-weight:700; margin-left:auto;">🖨 Print All / Save PDF</button>
  <button onclick="window.close()" style="padding:8px 18px; font-size:12px; cursor:pointer; border:1px solid #ccc; border-radius:6px;">Close</button>
</div>

{$bodyHtml}

<script>
  window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 500); });
</script>
</body>
</html>
HTML;
        exit;
    }

    // ── CSV Download ───────────────────────────────────────────────

    private function streamCsv(array $cs, array $students, array $sbaMap, array $examMap): never {
        $filename = $this->buildFilename($cs, 'csv');

        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        header('Cache-Control: no-cache');
        header('Pragma: no-cache');

        $out = fopen('php://output', 'w');

        // UTF-8 BOM for Excel compatibility
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

        // Metadata rows
        $this->csvLine($out, ['# School', \Config::get('school_name', 'Uaddara Basic School')]);
        $this->csvLine($out, ['# Class', $cs['class_name'] . ($cs['section'] ? " ({$cs['section']})" : '')]);
        $this->csvLine($out, ['# Subject', $cs['subject_name']]);
        $this->csvLine($out, ['# Term', $cs['term_name']]);
        $this->csvLine($out, ['# Academic Year', $cs['year_name']]);
        $this->csvLine($out, ['# Generated', date('d M Y, g:i A')]);
        $this->csvLine($out, []);

        // Headers
        $this->csvLine($out, [
            '#', 'Student ID', 'Student Name', 'Gender',
            'Class Test (15)', 'Group Work (15)', 'Project (15)', 'Indiv. Test (15)',
            'SBA Total (60)', 'SBA (50%)',
            'Exam Raw (100)', 'Exam (50%)',
            'Total (100)',
        ]);

        foreach ($students as $i => $s) {
            $sid  = $s['id'];
            $sba  = $sbaMap[$sid]  ?? [];
            $exam = $examMap[$sid] ?? [];

            $classScore = $sba['class_score'] ?? null;
            $examScore  = $exam['exam_score']  ?? null;
            $overall    = ($classScore !== null || $examScore !== null)
                ? round((float)$classScore + (float)$examScore, 0)
                : '';

            $this->csvLine($out, [
                $i + 1,
                $s['student_id_number'],
                $s['full_name'],
                $s['gender'] ?? '',
                $this->fmt($sba['class_test']     ?? null),
                $this->fmt($sba['group_work']      ?? null),
                $this->fmt($sba['project']         ?? null),
                $this->fmt($sba['individual_test'] ?? null),
                $this->fmt($sba['sub_total']       ?? null),
                $this->fmt($classScore),
                $this->fmt($exam['raw_score']      ?? null),
                $this->fmt($examScore),
                $overall !== '' ? (int)$overall : '',
            ]);
        }

        fclose($out);
        exit;
    }

    /** One CSV line. The escape character is given, as PHP 8.4 deprecates leaving it out. */
    private function csvLine($out, array $fields): void {
        fputcsv($out, $fields, ',', '"', '');
    }

    // ── Excel (.xlsx) Download ────────────────────────────────────

    /**
     * A real .xlsx (the old Excel-2003 XML saved as .xls made Excel warn that the
     * file "might be corrupted or unsafe", and phones could not open it).
     */
    private function streamExcel(array $cs, array $students, array $sbaMap, array $examMap): never {
        require_once PRIVATE_PATH . '/src/Helpers/XlsxWriter.php';

        $school = \Config::get('school_name', 'Uaddara Basic School');
        $class  = $cs['class_name'] . ($cs['section'] ? " ({$cs['section']})" : '');
        $num    = fn($v) => ($v === null || $v === '') ? null : (float)$v;

        $x = new XlsxWriter('Score List');
        $x->row(["{$school} — Score List"], 'title');
        $x->row(["{$class} · {$cs['subject_name']} · {$cs['term_name']} · {$cs['year_name']}"], 'meta');
        $x->row(['Generated: ' . date('d M Y, g:i A')], 'meta');
        $x->row([]);
        $x->row([
            '#', 'Student ID', 'Student Name', 'Gender',
            'Class Test (15)', 'Group Work (15)', 'Project (15)', 'Indiv. Test (15)',
            'SBA Total (60)', 'SBA (50%)',
            'Exam Raw (100)', 'Exam (50%)',
            'Total (100)',
        ], 'banner');

        foreach ($students as $i => $s) {
            $sba  = $sbaMap[$s['id']]  ?? [];
            $exam = $examMap[$s['id']] ?? [];
            $classScore = $sba['class_score'] ?? null;
            $examScore  = $exam['exam_score']  ?? null;
            $overall    = ($classScore !== null || $examScore !== null)
                ? (int)round((float)$classScore + (float)$examScore, 0)
                : null;

            $x->row([
                $i + 1,
                (string)$s['student_id_number'],
                ['v' => $s['full_name'], 's' => 'bold'],
                (string)($s['gender'] ?? ''),
                $num($sba['class_test']      ?? null),
                $num($sba['group_work']      ?? null),
                $num($sba['project']         ?? null),
                $num($sba['individual_test'] ?? null),
                ['v' => $num($sba['sub_total'] ?? null), 's' => 'bold'],
                ['v' => $num($classScore), 's' => 'bold'],
                $num($exam['raw_score'] ?? null),
                ['v' => $num($examScore), 's' => 'bold'],
                ['v' => $overall, 's' => 'total'],
            ]);
        }
        $x->widths([5, 11, 34, 9, 11, 11, 11, 11, 11, 10, 11, 10, 10]);
        $x->send($this->buildFilename($cs, 'xlsx'));
        exit;
    }
}
