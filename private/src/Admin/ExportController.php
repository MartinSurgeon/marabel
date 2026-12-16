<?php
/**
 * Data Export Centre (admin): students, teachers, results, attendance and SMS
 * history as an Excel workbook (.xlsx) or CSV.
 *
 * The page (templates/admin/export.php) draws its column checkboxes from
 * COLUMNS and REQUIRED below, so the page and the file always agree.
 *
 * Results and attendance follow the class a child was in THAT term, so a past
 * term still exports correctly after promotion or graduation.
 */

require_once PRIVATE_PATH . '/src/Helpers/XlsxWriter.php';
require_once PRIVATE_PATH . '/src/Helpers/ResultCalculator.php';

class ExportController
{
    /** type => [column => heading]. The order here is the order in the file. */
    public const COLUMNS = [
        'students' => [
            'student_id_number' => 'Student ID',
            'full_name'         => 'Full Name',
            'gender'            => 'Gender',
            'date_of_birth'     => 'Date of Birth',
            'class_name'        => 'Class',
            'status'            => 'Status',
            'parent_name'       => 'Parent / Guardian',
            'parent_phone'      => 'Parent Phone',
        ],
        'staff' => [
            'full_name'    => 'Full Name',
            'gender'       => 'Gender',
            'email'        => 'Email',
            'phone'        => 'Phone',
            'form_classes' => 'Form Teacher Of',
            'subjects'     => 'Subjects Taught (this term)',
            'status'       => 'Status',
            'last_login'   => 'Last Login',
        ],
        'results' => [
            'student_id_number' => 'Student ID',
            'full_name'         => 'Full Name',
            'gender'            => 'Gender',
            'class_name'        => 'Class',
            'subject_scores'    => 'Each Subject (score out of 100)',
            'total_score'       => 'Total Score',
            'average'           => 'Average',
            'subject_count'     => 'No. of Subjects',
            'class_position'    => 'Class Position',
            'aggregate_grade'   => 'Aggregate (JHS, best 6)',
            'report_status'     => 'Report Status',
        ],
        'attendance' => [
            'student_id_number' => 'Student ID',
            'full_name'         => 'Full Name',
            'gender'            => 'Gender',
            'class_name'        => 'Class',
            'days_present'      => 'Days Present',
            'days_absent'       => 'Days Absent',
            'school_days'       => 'School Days in Term',
            'attendance_rate'   => 'Attendance %',
        ],
        'sms' => [
            'sent_at'         => 'Date & Time Sent',
            'sms_type'        => 'Message Type',
            'recipient_phone' => 'Recipient Phone',
            'status'          => 'Delivery Status',
            'reason'          => 'Delivery Note',
            'message'         => 'Message',
        ],
    ];

    /** Always in the file, so every row can be matched to a person or a date. */
    public const REQUIRED = [
        'students'   => ['full_name'],
        'staff'      => ['full_name'],
        'results'    => ['student_id_number', 'full_name'],
        'attendance' => ['student_id_number', 'full_name'],
        'sms'        => ['sent_at'],
    ];

    /** Numbers in Excel. Everything else stays text, so 0244… and ID 0012 keep their zeros. */
    private const NUMBERS = ['total_score', 'average', 'subject_count', 'class_position', 'aggregate_grade',
                             'days_present', 'days_absent', 'school_days', 'attendance_rate'];

    /** Real dates in Excel (true = with the time). */
    private const DATES = ['date_of_birth' => false, 'last_login' => true, 'sent_at' => true];

    /** Long text: wrapped in Excel instead of one very wide column. */
    private const WRAP = ['subjects', 'message'];

    private const SMS_STATUS = [
        'delivered' => 'Delivered', 'pending' => 'Waiting', 'sent' => 'Not tracked', 'undelivered' => 'Not delivered',
        'expired' => 'Expired', 'rejected' => 'Rejected', 'failed' => 'Failed',
    ];
    private const SMS_TYPES = ['otp' => 'Login code', 'report_card' => 'Report card', 'broadcast' => 'Broadcast', 'reminder' => 'Reminder'];

    /** class id => "BASIC 5 A", in school order */
    private array $classLabels = [];
    /** class id => [academic year id, "2026/2027"] */
    private array $classYears = [];

    public function handle(): void
    {
        Session::requireRole('admin');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = (string)($_POST['_action'] ?? '');
            if (!CSRF::verify()) {
                if ($action === 'preview') {
                    $this->json(['ok' => false, 'level' => 'error', 'message' => 'Your session expired. Reload the page to continue.']);
                }
                Session::flash('error', 'Your session expired. Please try the export again.');
                $this->redirect();
            }
            if ($action === 'preview') {
                $this->preview();
            }
            if ($action === 'generate_export') {
                $this->generate();
            }
            $this->redirect();
        }

        // Page data
        global $classes, $terms, $activeYearId, $exportPrefs;
        $classes = $this->classes();
        $terms   = DB::query(
            "SELECT t.id, t.name, t.academic_year_id, t.is_active, ay.year_name
             FROM terms t
             JOIN academic_years ay ON ay.id = t.academic_year_id
             ORDER BY ay.year_name DESC, t.term_number DESC"
        );
        $activeYearId = $this->activeYearId();
        $exportPrefs  = $_SESSION['export_prefs'] ?? [];
    }

    // ── Building the file ───────────────────────────────────────

    private function generate(): never
    {
        $file = $this->prepare(false);
        if (isset($file['error'])) {
            $this->fail($file['error'], $file['level']);
        }
        $this->send($file['format'], $file['name'], $file['sheet'], $file['columns'], $file['rows']);
    }

    /**
     * What the download would contain, as JSON, so the page can show the number
     * of records and the file name before anything is downloaded.
     */
    private function preview(): never
    {
        session_write_close();   // counting must not hold up the admin's other tabs
        $file = $this->prepare(true);
        if (isset($file['error'])) {
            $this->json(['ok' => false, 'level' => $file['level'], 'message' => $file['error']]);
        }
        $this->json([
            'ok'       => true,
            'rows'     => count($file['rows']),
            'columns'  => count($file['columns']),
            'filename' => XlsxWriter::safeFilename($file['name'] . ($file['format'] === 'csv' ? '.csv' : '.xlsx')),
        ]);
    }

    /**
     * Checks the choices and builds the rows.
     * Returns the file (format, name, sheet, columns, rows) or ['error' => message, 'level' => error|warning].
     * $preview: only counting, so choices are not remembered and results already
     * worked out are not worked out again.
     */
    private function prepare(bool $preview): array
    {
        $problem = fn(string $message, string $level = 'error') => ['error' => $message, 'level' => $level];

        $type = (string)($_POST['export_type'] ?? '');
        if (!isset(self::COLUMNS[$type])) {
            return $problem('Choose what to export first.');
        }
        $format  = ($_POST['export_format'] ?? 'excel') === 'csv' ? 'csv' : 'excel';
        $status  = ($_POST['status'] ?? 'active') === 'all' ? 'all' : 'active';
        $classId = ctype_digit((string)($_POST['class_id'] ?? '')) ? (int)$_POST['class_id'] : 0;   // 0 = all classes
        $termId  = (int)($_POST['term_id'] ?? 0);

        // Only known columns, in the file's own order; the required ones always
        $asked  = array_map('strval', (array)($_POST['columns'] ?? []));
        $picked = array_values(array_intersect(array_keys(self::COLUMNS[$type]), array_merge($asked, self::REQUIRED[$type])));

        // Remember the choices for the next visit (this login)
        if (!$preview) {
            $prefs = $_SESSION['export_prefs'] ?? [];
            $prefs = array_merge($prefs, ['type' => $type, 'format' => $format, 'status' => $status, 'class_id' => $classId, 'term_id' => $termId]);
            $prefs['columns'][$type] = $picked;
            $_SESSION['export_prefs'] = $prefs;
        }

        $this->classes();   // fills $this->classLabels

        $term = null;
        if (in_array($type, ['results', 'attendance'], true)) {
            $term = DB::queryOne(
                "SELECT t.id, t.name, t.academic_year_id, t.total_school_days, ay.year_name
                 FROM terms t JOIN academic_years ay ON ay.id = t.academic_year_id
                 WHERE t.id = ?",
                [$termId]
            );
            if (!$term) return $problem('Choose a term to export.');
        }

        $class = null;
        if ($classId && in_array($type, ['students', 'results', 'attendance'], true)) {
            $class = DB::queryOne(
                "SELECT c.id, c.academic_year_id, ay.year_name
                 FROM classes c JOIN academic_years ay ON ay.id = c.academic_year_id
                 WHERE c.id = ?",
                [$classId]
            );
            if (!$class) return $problem('That class no longer exists. Choose another class.');
            if ($term && (int)$class['academic_year_id'] !== (int)$term['academic_year_id']) {
                return $problem(sprintf(
                    '%s (%s) is not a class in %s %s. Choose a class from that year, or All classes.',
                    $this->classLabels[$classId], $class['year_name'], $term['year_name'], $term['name']
                ));
            }
        }

        $columns = array_intersect_key(self::COLUMNS[$type], array_flip($picked));
        $rows = match ($type) {
            'students'   => $this->students($class, $status),
            'staff'      => $this->staff($status),
            'results'    => $this->results($term, $class, $columns, !$preview),
            'attendance' => $this->attendance($term, $class),
            'sms'        => $this->smsHistory(),
        };

        $where     = $class ? $this->classLabels[$classId] : 'All classes';
        $scope     = $class ? $this->classLabels[$classId] : 'any class';
        $termLabel = $term ? str_replace('/', '-', $term['year_name']) . ' ' . $term['name'] : '';
        if (!$rows) {
            return $problem(match ($type) {
                'students'   => "No students to export for {$scope}" . ($status === 'active' ? ' (current students only).' : '.'),
                'staff'      => 'No teachers to export.',
                'results'    => "No results recorded for {$scope} in {$term['year_name']} {$term['name']} yet. Results appear once teachers enter scores.",
                'attendance' => "No attendance has been entered for {$scope} in {$term['year_name']} {$term['name']} yet.",
                'sms'        => 'No SMS has been sent yet, so there is nothing to export.',
            }, 'warning');
        }

        $today = (new DateTime('now', new DateTimeZone('Africa/Accra')))->format('Y-m-d');
        [$name, $sheet] = match ($type) {
            'students'   => ["Students - {$where}" . ($status === 'all' ? ' - incl. former' : ''), 'Students'],
            'staff'      => ['Teachers' . ($status === 'all' ? ' - incl. inactive' : ''), 'Teachers'],
            'results'    => ["Results - {$where} - {$termLabel}", "Results {$termLabel}"],
            'attendance' => ["Attendance - {$where} - {$termLabel}", "Attendance {$termLabel}"],
            'sms'        => ['SMS History', 'SMS History'],
        };

        return ['format' => $format, 'name' => "{$name} - {$today}", 'sheet' => $sheet, 'columns' => $columns, 'rows' => $rows];
    }

    private function students(?array $class, string $status): array
    {
        $where = ['1=1'];
        $params = [];
        if ($class) {
            $where[] = 's.current_class_id = ?';
            $params[] = $class['id'];
        }
        if ($status === 'active') {
            $where[] = "s.status = 'active'";
        }

        $rows = DB::query(
            "SELECT s.student_id_number, s.full_name, s.gender, s.date_of_birth, s.status, s.current_class_id AS class_id,
                    (SELECT GROUP_CONCAT(u.full_name ORDER BY sp.is_primary DESC, u.full_name SEPARATOR ' / ')
                     FROM student_parents sp JOIN users u ON u.id = sp.parent_user_id
                     WHERE sp.student_id = s.id) AS parent_name,
                    (SELECT GROUP_CONCAT(IFNULL(NULLIF(u.phone, ''), 'no phone') ORDER BY sp.is_primary DESC, u.full_name SEPARATOR ' / ')
                     FROM student_parents sp JOIN users u ON u.id = sp.parent_user_id
                     WHERE sp.student_id = s.id) AS parent_phone
             FROM students s
             WHERE " . implode(' AND ', $where) . "
             ORDER BY s.gender ASC, s.surname ASC, s.full_name ASC",
            $params
        );

        $thisYear = $this->activeYearId();
        foreach ($rows as &$r) {
            $cid = (int)$r['class_id'];
            $r['class_name'] = $this->classLabels[$cid] ?? '';
            // Graduates and leavers keep an old class: say which year it was
            if ($r['class_name'] !== '' && ($this->classYears[$cid][0] ?? $thisYear) !== $thisYear) {
                $r['class_name'] .= ' (' . $this->classYears[$cid][1] . ')';
            }
            $r['status'] = ucfirst((string)$r['status']);
        }
        unset($r);
        return $this->sortByClass($rows);
    }

    private function staff(string $status): array
    {
        $rows = DB::query(
            "SELECT id, full_name, gender, email, phone, is_active, last_login_at
             FROM users
             WHERE role = 'teacher'" . ($status === 'active' ? ' AND is_active = 1' : '') . "
             ORDER BY full_name ASC"
        );
        if (!$rows) return [];

        // Form classes this year; subjects in the current term
        $yearId = $this->activeYearId();
        $termId = (int)DB::queryValue("SELECT id FROM terms WHERE is_active = 1 LIMIT 1");
        $form = [];
        foreach (DB::query(
            "SELECT ct.teacher_id, ct.class_id FROM class_teachers ct
             JOIN classes c ON c.id = ct.class_id WHERE c.academic_year_id = ?",
            [$yearId]
        ) as $f) {
            $form[(int)$f['teacher_id']][] = (int)$f['class_id'];
        }
        $taught = [];
        foreach (DB::query(
            "SELECT cs.teacher_id, cs.class_id, sub.subject_name
             FROM class_subjects cs JOIN subjects sub ON sub.id = cs.subject_id
             WHERE cs.term_id = ? AND cs.teacher_id IS NOT NULL
             ORDER BY sub.sort_order, sub.subject_name",
            [$termId]
        ) as $t) {
            $taught[(int)$t['teacher_id']][$t['subject_name']][] = (int)$t['class_id'];
        }

        foreach ($rows as &$r) {
            $id = (int)$r['id'];
            $r['form_classes'] = implode(', ', $this->labels($form[$id] ?? []));
            $parts = [];
            foreach ($taught[$id] ?? [] as $subject => $classIds) {
                $parts[] = $subject . ' (' . implode(', ', $this->labels($classIds)) . ')';
            }
            $r['subjects']   = implode('; ', $parts);
            $r['status']     = $r['is_active'] ? 'Active' : 'Inactive';
            $r['last_login'] = $r['last_login_at'];
        }
        unset($r);
        return $rows;
    }

    /** $recompute false (preview): only classes never worked out are worked out, so counting stays quick. */
    private function results(array $term, ?array $class, array &$columns, bool $recompute = true): array
    {
        $termId = (int)$term['id'];

        // Draft classes are worked out again from the latest scores, as report-card
        // previews are; published classes stay exactly as published.
        $classIds = $class
            ? [(int)$class['id']]
            : array_map('intval', array_column(DB::query("SELECT DISTINCT class_id FROM class_subjects WHERE term_id = ?", [$termId]), 'class_id'));
        $published = array_flip(array_map('intval', array_column(
            DB::query("SELECT class_id FROM report_card_locks WHERE term_id = ? AND is_published = 1", [$termId]), 'class_id'
        )));
        $done = $recompute ? [] : array_flip(array_map('intval', array_column(
            DB::query("SELECT DISTINCT class_id FROM student_aggregates WHERE term_id = ?", [$termId]), 'class_id'
        )));
        foreach ($classIds as $cid) {
            // Current term: no leftover results for pupils who have left the class
            ResultCalculator::clearLeavers($cid, $termId);
            if (!isset($published[$cid]) && !isset($done[$cid])) {
                ResultCalculator::compute($cid, $termId);
            }
        }

        $classSql = $class ? ' AND sa.class_id = ?' : '';
        $params   = $class ? [$termId, $class['id']] : [$termId];
        $rows = DB::query(
            "SELECT sa.student_id, sa.class_id, sa.aggregate_score, sa.class_position, sa.number_of_subjects, sa.aggregate_grade,
                    s.student_id_number, s.full_name, s.gender
             FROM student_aggregates sa
             JOIN students s ON s.id = sa.student_id
             WHERE sa.term_id = ?{$classSql}
             ORDER BY s.gender ASC, s.surname ASC, s.full_name ASC",
            $params
        );
        if (!$rows) return [];

        // Children on the class list with no scores at all are listed too (blank),
        // so gaps are easy to spot. Only in classes that have results this term.
        $withResults = array_values(array_unique(array_map('intval', array_column($rows, 'class_id'))));
        $in = implode(',', array_fill(0, count($withResults), '?'));
        $missing = DB::query(
            "SELECT s.id AS student_id, s.current_class_id AS class_id, s.student_id_number, s.full_name, s.gender
             FROM students s
             WHERE s.status = 'active' AND s.current_class_id IN ({$in})
               AND s.id NOT IN (SELECT student_id FROM student_aggregates WHERE term_id = ?)
             ORDER BY s.gender ASC, s.surname ASC, s.full_name ASC",
            array_merge($withResults, [$termId])
        );

        // Subject scores, one column per subject (same name across classes = same column)
        $scores = [];
        if (isset($columns['subject_scores'])) {
            $order = [];
            foreach (DB::query(
                "SELECT cps.student_id, cs.class_id, sub.subject_name, sub.sort_order, cps.overall_total
                 FROM computed_scores cps
                 JOIN class_subjects cs ON cs.id = cps.class_subject_id
                 JOIN subjects sub ON sub.id = cs.subject_id
                 WHERE cps.term_id = ?" . ($class ? ' AND cs.class_id = ?' : ''),
                $params
            ) as $sc) {
                $name = $sc['subject_name'];
                $order[$name] = min($order[$name] ?? PHP_INT_MAX, (int)$sc['sort_order']);
                $scores[(int)$sc['student_id']][(int)$sc['class_id']][$name] = $sc['overall_total'];
            }
            uksort($order, fn($a, $b) => [$order[$a], $a] <=> [$order[$b], $b]);
            $subjectCols = [];
            foreach (array_keys($order) as $name) {
                $subjectCols['subj:' . $name] = $name;
            }
            // Subjects go where the "Each Subject" column was
            $at = array_search('subject_scores', array_keys($columns), true);
            $columns = array_slice($columns, 0, $at, true) + $subjectCols + array_slice($columns, $at + 1, null, true);
        }

        $out = [];
        foreach (array_merge($rows, $missing) as $r) {
            $sid = (int)$r['student_id'];
            $cid = (int)$r['class_id'];
            $subjects = (int)($r['number_of_subjects'] ?? 0);
            $line = [
                'student_id_number' => $r['student_id_number'],
                'full_name'         => $r['full_name'],
                'gender'            => $r['gender'],
                'class_id'          => $cid,
                'class_name'        => $this->classLabels[$cid] ?? '',
                'total_score'       => $r['aggregate_score'] ?? null,
                'average'           => $subjects ? round((float)$r['aggregate_score'] / $subjects, 1) : null,
                'subject_count'     => $subjects ?: null,
                'class_position'    => $r['class_position'] ?? null,
                'aggregate_grade'   => $r['aggregate_grade'] ?? null,
                'report_status'     => isset($r['aggregate_score'])
                    ? (isset($published[$cid]) ? 'Published' : 'Draft (not published)')
                    : 'No scores entered',
            ];
            foreach ($scores[$sid][$cid] ?? [] as $name => $total) {
                $line['subj:' . $name] = $total;
            }
            $out[] = $line;
        }

        // Class by class; inside a class by position (no position last), then name
        usort($out, function ($a, $b) {
            $pa = $a['class_position'] === null ? PHP_INT_MAX : (int)$a['class_position'];
            $pb = $b['class_position'] === null ? PHP_INT_MAX : (int)$b['class_position'];
            return [$this->classOrder($a['class_id']), $pa] <=> [$this->classOrder($b['class_id']), $pb];
        });
        return $out;
    }

    private function attendance(array $term, ?array $class): array
    {
        $termId    = (int)$term['id'];
        $schoolDays = (int)($term['total_school_days'] ?? 0);
        $roster    = $this->termRoster($term);
        $present   = array_column(DB::query("SELECT student_id, days_present FROM attendance WHERE term_id = ?", [$termId]), 'days_present', 'student_id');

        // Anyone with an attendance record that term, plus the rest of the class list
        // in classes where attendance has been entered (so a missing child stands out)
        $ids = array_unique(array_merge(array_keys($roster), array_map('intval', array_keys($present))));
        if (!$ids || !$present) return [];
        $entered = [];
        foreach (array_keys($present) as $sid) {
            if (isset($roster[(int)$sid])) $entered[$roster[(int)$sid]] = true;
        }

        $rows = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach (DB::query(
                "SELECT id, student_id_number, full_name, gender, status, current_class_id
                 FROM students WHERE id IN ({$in})
                 ORDER BY gender ASC, surname ASC, full_name ASC",
                $chunk
            ) as $s) {
                $sid = (int)$s['id'];
                $has = array_key_exists($sid, $present);
                $cid = $roster[$sid] ?? (int)$s['current_class_id'];
                if (!$has && ($s['status'] !== 'active' || !isset($entered[$cid]))) continue;
                if ($class && $cid !== (int)$class['id']) continue;

                $days = $has && $present[$sid] !== null ? (int)$present[$sid] : null;
                $rows[] = [
                    'student_id_number' => $s['student_id_number'],
                    'full_name'         => $s['full_name'],
                    'gender'            => $s['gender'],
                    'class_id'          => $cid,
                    'class_name'        => $this->classLabels[$cid] ?? '',
                    'days_present'      => $days,
                    'days_absent'       => ($days !== null && $schoolDays > 0) ? max(0, $schoolDays - $days) : null,
                    'school_days'       => $schoolDays ?: null,
                    'attendance_rate'   => ($days !== null && $schoolDays > 0) ? round(min(100, $days / $schoolDays * 100), 1) : null,
                ];
            }
        }
        return $this->sortByClass($rows);
    }

    private function smsHistory(): array
    {
        $rows = DB::query(
            "SELECT sent_at, sms_type, recipient_phone, status, status_code, message
             FROM sms_logs ORDER BY sent_at DESC, id DESC"
        );
        foreach ($rows as &$r) {
            $r['reason']   = $r['status_code'] ? SMS::statusLabel((int)$r['status_code']) : '';
            $r['status']   = self::SMS_STATUS[$r['status']] ?? ucfirst((string)$r['status']);
            // Passwords (welcome messages) and login codes never leave in a file
            $msg = preg_replace('/(pass(?:word|code)(?:\s+is)?\s*[:=]\s*|pass(?:word|code)\s+is\s+)\S+/i', '$1••••', (string)$r['message']);
            $r['message']  = $r['sms_type'] === 'otp' ? preg_replace('/\d{4,8}/', '••••', $msg) : $msg;
            $r['sms_type'] = self::SMS_TYPES[$r['sms_type']] ?? ucfirst((string)$r['sms_type']);
        }
        unset($r);
        return $rows;
    }

    // ── Output ──────────────────────────────────────────────────

    private function send(string $format, string $name, string $sheet, array $columns, array $rows): never
    {
        // Lets the page know the download has started, so it can stop its spinner
        $token = (string)($_POST['download_token'] ?? '');
        if (preg_match('/^[A-Za-z0-9]{8,64}$/', $token)) {
            setcookie('export_done', $token, ['expires' => time() + 120, 'path' => '/', 'samesite' => 'Lax']);
        }

        if ($format === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header(XlsxWriter::disposition("{$name}.csv"));
            header('Cache-Control: no-store, no-cache');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // so Excel reads the names as UTF-8
            fputcsv($out, array_values($columns), ',', '"', '');
            foreach ($rows as $r) {
                $line = [];
                foreach (array_keys($columns) as $key) {
                    $line[] = $this->csvValue($key, $r[$key] ?? null);
                }
                fputcsv($out, $line, ',', '"', '');
            }
            fclose($out);
            exit;
        }

        $x = new XlsxWriter($sheet);
        $x->row(array_values($columns), 'header');
        foreach ($rows as $r) {
            $line = [];
            foreach (array_keys($columns) as $key) {
                $line[] = $this->xlsxValue($key, $r[$key] ?? null);
            }
            $x->row($line);
        }
        $widths = [];
        foreach (array_keys($columns) as $i => $key) {
            if (in_array($key, self::WRAP, true)) $widths[$i] = $key === 'message' ? 60 : 45;
        }
        if ($widths) $x->widths($widths);
        $x->send("{$name}.xlsx");
        exit;
    }

    private function xlsxValue(string $key, mixed $v): mixed
    {
        if ($v === null || $v === '') return null;
        if (isset(self::DATES[$key])) return XlsxWriter::date((string)$v, self::DATES[$key]);
        if (in_array($key, self::NUMBERS, true) || str_starts_with($key, 'subj:')) {
            return is_numeric($v) ? $v + 0 : (string)$v;
        }
        if (in_array($key, self::WRAP, true)) return ['v' => (string)$v, 's' => 'wrap'];
        return (string)$v;
    }

    private function csvValue(string $key, mixed $v): string
    {
        if ($v === null) return '';
        $v = (string)$v;
        if (isset(self::DATES[$key]) && self::DATES[$key]) {
            $v = substr($v, 0, 16);                            // 2026-12-02 14:05
        }
        if (in_array($key, self::NUMBERS, true) || str_starts_with($key, 'subj:')) {
            return is_numeric($v) ? (string)($v + 0) : $v;     // 12.50 → 12.5
        }
        $v = str_replace(["\r\n", "\r", "\n"], ' ', $v);
        // A cell starting with = + - @ would run as a formula when opened in Excel
        if (preg_match('/^[=@\t]/', $v) || (preg_match('/^[+\-]/', $v) && !is_numeric($v))) {
            $v = "'" . $v;
        }
        return $v;
    }

    // ── Helpers ─────────────────────────────────────────────────

    /** All classes in school order (level, then BASIC 2 before BASIC 10, then section). */
    private function classes(): array
    {
        $classes = DB::query(
            "SELECT c.id, c.class_name, c.section, c.academic_year_id, ay.year_name,
                    sl.name AS level_name, sl.sort_order
             FROM classes c
             JOIN school_levels sl ON sl.id = c.level_id
             JOIN academic_years ay ON ay.id = c.academic_year_id"
        );
        usort($classes, fn($a, $b) =>
            (int)$a['sort_order'] <=> (int)$b['sort_order']
            ?: strnatcasecmp($a['class_name'], $b['class_name'])
            ?: strcmp((string)$a['section'], (string)$b['section'])
            ?: strcmp($b['year_name'], $a['year_name'])
        );
        $this->classLabels = $this->classYears = [];
        foreach ($classes as &$c) {
            $c['label'] = trim($c['class_name'] . ' ' . ($c['section'] ?? ''));
            $this->classLabels[(int)$c['id']] = $c['label'];
            $this->classYears[(int)$c['id']]  = [(int)$c['academic_year_id'], $c['year_name']];
        }
        unset($c);
        return $classes;
    }

    private function classOrder(int $classId): int
    {
        static $pos = null;
        $pos ??= array_flip(array_keys($this->classLabels));
        return $pos[$classId] ?? PHP_INT_MAX;
    }

    /** Stable sort: class by class, keeping the order the query gave inside each class. */
    private function sortByClass(array $rows): array
    {
        usort($rows, fn($a, $b) => $this->classOrder((int)$a['class_id']) <=> $this->classOrder((int)$b['class_id']));
        return $rows;
    }

    private function labels(array $classIds): array
    {
        usort($classIds, fn($a, $b) => $this->classOrder($a) <=> $this->classOrder($b));
        return array_map(fn($id) => $this->classLabels[$id] ?? '', array_unique($classIds));
    }

    /**
     * Which class each child was in for a term: recorded results first, then any
     * score entered that term, then the current class when it is in that term's year.
     */
    private function termRoster(array $term): array
    {
        $termId = (int)$term['id'];
        $map = [];
        foreach (DB::query(
            "SELECT s.id, s.current_class_id FROM students s
             JOIN classes c ON c.id = s.current_class_id
             WHERE c.academic_year_id = ?",
            [$term['academic_year_id']]
        ) as $r) {
            $map[(int)$r['id']] = (int)$r['current_class_id'];
        }
        foreach (DB::query(
            "SELECT x.student_id, cs.class_id FROM (
                 SELECT student_id, class_subject_id FROM sba_component_scores WHERE term_id = ?
                 UNION SELECT student_id, class_subject_id FROM exam_scores WHERE term_id = ?
             ) x JOIN class_subjects cs ON cs.id = x.class_subject_id",
            [$termId, $termId]
        ) as $r) {
            $map[(int)$r['student_id']] = (int)$r['class_id'];
        }
        foreach (DB::query("SELECT student_id, class_id FROM student_aggregates WHERE term_id = ?", [$termId]) as $r) {
            $map[(int)$r['student_id']] = (int)$r['class_id'];
        }
        // Current term: an active child is in their class now, even if they were
        // moved mid-term and still have marks in the old class
        if (!empty($term['is_active'])) {
            foreach (DB::query(
                "SELECT s.id, s.current_class_id FROM students s
                 JOIN classes c ON c.id = s.current_class_id
                 WHERE s.status = 'active' AND c.academic_year_id = ?",
                [$term['academic_year_id']]
            ) as $r) {
                $map[(int)$r['id']] = (int)$r['current_class_id'];
            }
        }
        return $map;
    }

    private function activeYearId(): int
    {
        return (int)(DB::queryValue("SELECT academic_year_id FROM terms WHERE is_active = 1 LIMIT 1")
            ?: DB::queryValue("SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1")
            ?: 0);
    }

    private function json(array $data): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function fail(string $message, string $type = 'error'): never
    {
        Session::flash($type, $message);
        $this->redirect();
    }

    private function redirect(): never
    {
        $base = defined('APP_BASE') ? APP_BASE : '';
        header("Location: {$base}/admin/export");
        exit;
    }
}
