<?php
/**
 * System status — the checks behind Admin → System Check, also used by the
 * Telegram bot (/status, /errors, /progress, and the deploy and morning messages).
 *
 * Three kinds of fault have taken the live site down, and each has a check:
 *   - a code file not uploaded (Guard.php, Oct 2026; the Speed Tests & Mocks
 *     controllers, Nov 2026),
 *   - a database update not run (student_promotions.from_class_id, Sep 2026),
 *   - plus the most recent fatal errors from PHP's log.
 */

class SystemStatus {

    /** Files every install needs besides route controllers/templates and helpers. */
    private const EXTRA_FILES = [
        'private/config/app.php'                   => 'Settings',
        'private/config/database.php'              => 'Database connection',
        'private/src/routes.php'                   => 'Page list (every page)',
        'private/src/Engine/GradingEngine.php'     => 'Grades and positions',
        'private/src/Helpers/ResultCalculator.php' => 'Report card totals',
        'private/src/Helpers/RemarkBank.php'       => 'Quick remarks (both remark pages)',
        'private/src/Helpers/XlsxWriter.php'       => 'Excel downloads (Data Export, score sheets)',
        'private/src/Helpers/SchoolCalendar.php'   => 'Academic Years & Terms, Session Transition',
        'private/cli/telegram.php'                 => 'Telegram deploy, activity and morning messages',
        'templates/layout/header.php'              => 'Page layout',
        'templates/layout/sidebar.php'             => 'Page layout',
        'templates/layout/footer.php'              => 'Page layout',
        'templates/layout/remarks_ui.php'          => 'Quick-remark picker (both remark pages)',
        'assets/css/app.css'                       => 'Styles',
        'assets/js/app.js'                         => 'Scripts',
        'assets/css/remarks.css'                   => 'Remark pages styles',
        'assets/js/remarks.js'                     => 'Remark pages autosave and picker',
    ];

    /** What each optional helper does, for the file list. */
    private const OPTIONAL_PURPOSE = [
        'ErrorHandler' => 'Clear error messages instead of blank pages',
        'Telegram'     => 'Telegram alerts',
        'Activity'     => 'Telegram activity digest',
        'SystemStatus' => 'System Check and Telegram status',
    ];

    /** Routes that legitimately have no template file. */
    private const NO_TEMPLATE = ['/logout', '/debug'];

    // ── Checks ──────────────────────────────────────────────────────

    /** @return array<int, array{path: string, purpose: string, ok: bool}> problems first */
    public static function files(): array {
        global $routes, $coreHelpers, $optionalHelpers;
        $want = [];

        foreach ($coreHelpers ?? [] as $helper) {
            $want["private/src/Helpers/{$helper}.php"] = 'Core helper (every page)';
        }
        foreach ($optionalHelpers ?? [] as $helper) {
            $want["private/src/Helpers/{$helper}.php"] = self::OPTIONAL_PURPOSE[$helper] ?? 'Helper';
        }
        foreach (self::EXTRA_FILES as $path => $purpose) {
            $want[$path] = $purpose;
        }
        foreach ($routes ?? [] as $uri => [$template, , $controller]) {
            if ($controller) {
                $want['private/src/' . str_replace('\\', '/', $controller) . '.php'] = "Page {$uri}";
            }
            if ($template !== null && !in_array($uri, self::NO_TEMPLATE, true)) {
                $want["templates/{$template}.php"] ??= "Page {$uri}";
            }
        }

        $out = [];
        foreach ($want as $path => $purpose) {
            $out[] = ['path' => $path, 'purpose' => $purpose, 'ok' => is_file(ROOT_PATH . '/' . $path)];
        }
        usort($out, fn($a, $b) => [$a['ok'], $a['path']] <=> [$b['ok'], $b['path']]);
        return $out;
    }

    /** @return array<int, array{label: string, ok: ?bool, fix: string}> ok null = could not tell */
    public static function database(): array {
        $columns = fn(string $table, array $cols) => (int)DB::queryValue(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME IN (" . implode(',', array_fill(0, count($cols), '?')) . ")",
            array_merge([$table], $cols)
        ) === count($cols);
        $table = fn(string $name) => (bool)DB::queryValue(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
            [$name]
        );

        $checks = [
            ['Speed Tests & Mocks tables',
             fn() => $table('assessments') && $table('assessment_scores'),
             'private/database/create_assessments.sql'],
            ['School settings table',
             fn() => $table('system_settings'),
             'private/database/create_system_settings.sql'],
            ['Promotions: from/target class columns',
             fn() => $columns('student_promotions', ['from_class_id', 'target_class_id']),
             'private/database/fix_promotions_table.sql'],
            ['SMS delivery tracking columns',
             fn() => $columns('sms_logs', ['batch_id', 'message_id', 'status_code', 'status_checked_at']),
             'private/database/sms_delivery_tracking.sql'],
            ['Data safety rules (graduated status, score ranges)',
             fn() => str_contains((string)DB::queryValue(
                 "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'status'"
             ), 'graduated'),
             'private/database/fix_data_integrity.sql'],
        ];

        $out = [];
        foreach ($checks as [$label, $test, $fix]) {
            try {
                $ok = (bool)$test();
            } catch (Throwable) {
                $ok = null;
            }
            $out[] = ['label' => $label, 'ok' => $ok, 'fix' => $fix];
        }
        return $out;
    }

    /** @return array<int, array{label: string, value: string, ok: bool}> */
    public static function server(): array {
        $deployed = self::liveVersion();
        return [
            ['label' => 'Live version', 'value' => $deployed !== '' ? $deployed : 'Not deployed from Git yet (files uploaded by hand)', 'ok' => true],
            ['label' => 'PHP version', 'value' => PHP_VERSION, 'ok' => version_compare(PHP_VERSION, '8.1.0', '>=')],
            ['label' => 'PDO MySQL extension', 'value' => extension_loaded('pdo_mysql') ? 'Installed' : 'Missing', 'ok' => extension_loaded('pdo_mysql')],
            ['label' => 'Multibyte text (mbstring)', 'value' => extension_loaded('mbstring') ? 'Installed' : 'Missing', 'ok' => extension_loaded('mbstring')],
        ];
    }

    /**
     * School data problems in the current term that pages don't show on their own.
     * Each: key, label, items (plain lines; empty = fine), fix, link (or null).
     * @return array<int, array{key: string, label: string, items: array<int, string>, fix: string, link: ?string}>
     */
    public static function schoolData(): array {
        $label = fn(array $r) => trim($r['class_name'] . ' ' . ($r['section'] ?? '')) . ' · ' . $r['subject_name'];
        $run = function (callable $q): ?array {
            try { return $q(); } catch (Throwable) { return null; }
        };

        $noTeacher = $run(fn() => array_map(fn($r) => $label($r) . " ({$r['level_name']} subject)", DB::query(
            "SELECT c.class_name, c.section, s.subject_name, sl.name AS level_name
             FROM class_subjects cs
             JOIN terms t    ON t.id = cs.term_id AND t.is_active = 1
             JOIN classes c  ON c.id = cs.class_id
             JOIN subjects s ON s.id = cs.subject_id
             JOIN school_levels sl ON sl.id = s.level_id
             WHERE cs.teacher_id IS NULL
             ORDER BY c.class_name, c.section, s.subject_name"
        )));

        $twice = $run(fn() => array_map(fn($r) => $label($r) . " ({$r['n']} times)", DB::query(
            "SELECT c.class_name, c.section, s.subject_name, COUNT(*) AS n
             FROM class_subjects cs
             JOIN terms t    ON t.id = cs.term_id AND t.is_active = 1
             JOIN classes c  ON c.id = cs.class_id
             JOIN subjects s ON s.id = cs.subject_id
             GROUP BY cs.class_id, c.class_name, c.section, s.subject_name
             HAVING COUNT(*) > 1
             ORDER BY c.class_name, c.section"
        )));

        $leftovers = $run(fn() => array_map(
            fn($r) => trim($r['class_name'] . ' ' . ($r['section'] ?? '')) . ": {$r['pupils']} pupil" . ($r['pupils'] == 1 ? '' : 's'),
            DB::query(
                "SELECT c.class_name, c.section, COUNT(*) AS pupils
                 FROM student_aggregates sa
                 JOIN terms t    ON t.id = sa.term_id AND t.is_active = 1
                 JOIN classes c  ON c.id = sa.class_id
                 JOIN students s ON s.id = sa.student_id
                 WHERE NOT (s.current_class_id = sa.class_id AND s.status = 'active')
                   AND EXISTS (SELECT 1 FROM students m WHERE m.current_class_id = sa.class_id AND m.status = 'active')
                 GROUP BY sa.class_id, c.class_name, c.section
                 ORDER BY c.class_name, c.section"
            )
        ));

        return [
            ['key' => 'no_teacher', 'label' => 'Subjects with no teacher', 'items' => $noTeacher,
             'fix' => 'They show on Enter Scores but no teacher can see them. On the Teachers page, give each one a teacher or remove it.',
             'link' => '/admin/teachers#no-teacher'],
            ['key' => 'same_name', 'label' => 'Classes with the same subject twice', 'items' => $twice,
             'fix' => 'Keep the one with the marks. Remove the other from its teacher on the Teachers page, then remove it under "Subjects with no teacher".',
             'link' => '/admin/teachers#no-teacher'],
            ['key' => 'leftovers', 'label' => 'Results left behind by pupils who moved class or left', 'items' => $leftovers,
             'fix' => 'They add extra report cards to Bulk Print and raise the number in class. Clearing them keeps every mark.',
             'link' => null],
        ];
    }

    /** Written by .cpanel.yml on every Git deploy. */
    public static function liveVersion(): string {
        $file = PRIVATE_PATH . '/deployed.txt';
        return is_readable($file) ? trim((string)file_get_contents($file)) : '';
    }

    /** Problems only, as short plain-language lines. */
    public static function problems(): array {
        $out = [];
        foreach (self::files() as $f) {
            if (!$f['ok']) $out[] = "Missing file: {$f['path']}";
        }
        foreach (self::database() as $d) {
            if ($d['ok'] === false) $out[] = "Database update to run: {$d['fix']}";
        }
        foreach (self::server() as $s) {
            if (!$s['ok']) $out[] = "{$s['label']}: {$s['value']}";
        }
        return $out;
    }

    // ── PHP error log ───────────────────────────────────────────────

    /** The PHP error log the web server writes, if this process can read it. */
    public static function errorLogPath(): ?string {
        $candidates = [];
        $ini = (string)ini_get('error_log');
        if ($ini !== '') {
            // cPanel's default is a relative "error_log" next to the script (index.php)
            $candidates[] = preg_match('#^([a-zA-Z]:)?[\\\\/]#', $ini) ? $ini : ROOT_PATH . '/' . $ini;
        }
        $candidates[] = ROOT_PATH . '/error_log';   // where the site writes it when run from the command line
        foreach ($candidates as $path) {
            if (is_readable($path)) return $path;
        }
        return $ini !== '' ? $candidates[0] : null;
    }

    /**
     * Fatal errors from the end of the log, newest first.
     * @return array{0: ?string, 1: array<int, string>}
     */
    public static function recentErrors(int $limit = 15): array {
        $path = self::errorLogPath();
        if ($path === null || !is_readable($path)) return [$path, []];

        $size = (int)filesize($path);
        $fh   = fopen($path, 'rb');
        if (!$fh) return [$path, []];
        fseek($fh, max(0, $size - 200000));     // logs can be large: read only the end
        $tail = (string)stream_get_contents($fh);
        fclose($fh);

        $lines = array_filter(
            preg_split('/\R/', $tail),
            fn($l) => str_contains($l, 'PHP Fatal error') || str_contains($l, '[SBA-ERROR')
        );
        return [$path, array_slice(array_reverse(array_values($lines)), 0, $limit)];
    }

    /** When a log line was written ("[27-Nov-2026 11:25:01 UTC] …"), or null. */
    public static function errorTime(string $line): ?int {
        if (preg_match('/^\[([^\]]+)\]/', $line, $m)) {
            $t = strtotime($m[1]);
            return $t === false ? null : $t;
        }
        return null;
    }

    /** @return array<int, string> fatal errors logged since $since, newest first */
    public static function errorsSince(int $since): array {
        [, $lines] = self::recentErrors(200);
        return array_values(array_filter($lines, fn($l) => (self::errorTime($l) ?? 0) >= $since));
    }

    /** One log line, shortened for a phone screen. */
    public static function shortError(string $line): string {
        $when = self::errorTime($line);
        $text = preg_replace('/^\[[^\]]+\]\s*/', '', $line);
        $text = preg_replace('/^PHP Fatal error:\s*(Uncaught\s+)?/', '', $text);
        $text = str_replace([ROOT_PATH . '/', ROOT_PATH . '\\', str_replace('\\', '/', ROOT_PATH) . '/'], '', $text);
        $text = preg_replace('/\s+Stack trace:.*$/s', '', $text);
        return ($when ? Telegram::time($when, 'd M H:i') . ' — ' : '') . mb_strimwidth(trim($text), 0, 300, '…');
    }

    // ── Score entry progress ────────────────────────────────────────

    /**
     * Per class and subject, this term: how many students have all four SBA
     * parts and an exam score. Same rules as the teachers' progress cards.
     */
    public static function progress(): array {
        $term = DB::queryOne(
            "SELECT t.id, t.name, y.year_name FROM terms t
             JOIN academic_years y ON y.id = t.academic_year_id
             WHERE t.is_active = 1 LIMIT 1"
        );
        if (!$term) return ['term' => null, 'rows' => []];

        $complete = Guard::sbaCompleteSql('scs');
        $rows = DB::query(
            "SELECT c.id AS class_id, c.class_name, c.section, s.subject_name, u.full_name AS teacher,
                    (SELECT COUNT(*) FROM students st WHERE st.current_class_id = c.id AND st.status = 'active') AS students,
                    (SELECT COUNT(*) FROM sba_component_scores scs
                     JOIN students st2 ON st2.id = scs.student_id AND st2.current_class_id = c.id AND st2.status = 'active'
                     WHERE scs.class_subject_id = cs.id AND scs.term_id = ? AND {$complete}) AS sba_done,
                    (SELECT COUNT(*) FROM exam_scores es
                     JOIN students st3 ON st3.id = es.student_id AND st3.current_class_id = c.id AND st3.status = 'active'
                     WHERE es.class_subject_id = cs.id AND es.term_id = ? AND es.raw_score IS NOT NULL) AS exam_done
             FROM class_subjects cs
             JOIN classes c  ON c.id = cs.class_id
             JOIN subjects s ON s.id = cs.subject_id
             LEFT JOIN users u ON u.id = cs.teacher_id
             WHERE cs.term_id = ?
             ORDER BY c.class_name, c.section, s.sort_order, s.subject_name",
            [$term['id'], $term['id'], $term['id']]
        );
        return ['term' => $term, 'rows' => $rows];
    }

    /** "62%" style share, rounded down so 100% means really complete. */
    private static function pct(int $done, int $total): int {
        return $total > 0 ? (int)min(100, floor($done / $total * 100)) : 0;
    }

    // ── Telegram messages (HTML) ────────────────────────────────────

    public static function statusText(): string {
        $e        = fn($s) => Telegram::e((string)$s);
        $problems = self::problems();
        $version  = self::liveVersion();
        $errors24 = count(self::errorsSince(time() - 86400));

        $out  = "🩺 <b>System Check</b> — " . $e(Telegram::siteName()) . "\n";
        $out .= 'Live version: ' . ($version !== '' ? $e($version) : 'uploaded by hand') . "\n";
        if (!$problems) {
            $out .= "✅ Everything is in place: all files are on the server and every database update has been run.\n";
        } else {
            $out .= '⚠️ <b>' . count($problems) . ' problem' . (count($problems) === 1 ? '' : 's') . "</b>\n";
            foreach ($problems as $p) $out .= '• ' . $e($p) . "\n";
        }
        $out .= 'Errors in the last 24 hours: ' . ($errors24 ? "<b>{$errors24}</b> — send /errors" : 'none') . "\n";
        $out .= '<i>Checked ' . Telegram::time(time()) . '</i>';
        return $out;
    }

    public static function errorsText(int $limit = 8): string {
        [$path, $lines] = self::recentErrors($limit);
        if ($path === null || !is_readable((string)$path)) {
            return "🧯 <b>Errors</b>\nThe PHP error log cannot be read here. Check cPanel → Errors.";
        }
        if (!$lines) return "🧯 <b>Errors</b>\n✅ No fatal errors in the recent log.";

        $out = "🧯 <b>Latest errors</b> (newest first)\n";
        foreach ($lines as $i => $line) {
            $out .= ($i + 1) . '. ' . Telegram::e(self::shortError($line)) . "\n";
        }
        return $out . '<i>Old errors stay in the log after a fix — check the date.</i>';
    }

    public static function progressText(): string {
        $e = fn($s) => Telegram::e((string)$s);
        ['term' => $term, 'rows' => $rows] = self::progress();
        if (!$term) return "📊 <b>Score entry</b>\nNo active term is set.";
        if (!$rows) return "📊 <b>Score entry</b> — " . $e($term['year_name'] . ' ' . $term['name']) . "\nNo subjects are assigned this term.";

        // Group subjects by class
        $classes = [];
        $sbaDone = $examDone = $expected = 0;
        foreach ($rows as $r) {
            $key = trim($r['class_name'] . ' ' . ($r['section'] ?? ''));
            $classes[$key][] = $r;
            $sbaDone  += min((int)$r['sba_done'], (int)$r['students']);
            $examDone += min((int)$r['exam_done'], (int)$r['students']);
            $expected += (int)$r['students'];
        }

        $out  = '📊 <b>Score entry</b> — ' . $e($term['year_name'] . ' · ' . $term['name']) . "\n";
        $out .= 'Whole school: SBA ' . self::pct($sbaDone, $expected) . '% · Exams ' . self::pct($examDone, $expected) . "%\n\n";

        foreach ($classes as $name => $subjects) {
            $cSba = $cExam = $cAll = 0;
            $unfinished = [];
            foreach ($subjects as $r) {
                $n = (int)$r['students'];
                $cSba += min((int)$r['sba_done'], $n);
                $cExam += min((int)$r['exam_done'], $n);
                $cAll += $n;
                if ($n > 0 && ((int)$r['sba_done'] < $n || (int)$r['exam_done'] < $n)) {
                    $who = $r['teacher'] ? ' (' . $e(self::firstName($r['teacher'])) . ')' : ' (no teacher)';
                    $unfinished[] = $e($r['subject_name']) . $who . " SBA {$r['sba_done']}/{$n} · Exam {$r['exam_done']}/{$n}";
                }
            }
            if ($cAll === 0) {
                $out .= '⚪ <b>' . $e($name) . "</b> — no students\n";
                continue;
            }
            if (!$unfinished) {
                $out .= '✅ <b>' . $e($name) . "</b> — all scores in\n";
                continue;
            }
            $out .= '🟡 <b>' . $e($name) . '</b> — SBA ' . self::pct($cSba, $cAll) . '% · Exam ' . self::pct($cExam, $cAll) . "%\n";
            foreach (array_slice($unfinished, 0, 6) as $u) $out .= "   • {$u}\n";
            if (count($unfinished) > 6) $out .= '   • +' . (count($unfinished) - 6) . " more subjects\n";
        }
        return rtrim($out);
    }

    /** Short whole-school line for the morning summary. */
    public static function progressLine(): string {
        ['term' => $term, 'rows' => $rows] = self::progress();
        if (!$term || !$rows) return 'Score entry: nothing assigned this term.';
        $sba = $exam = $all = 0;
        $open = 0;
        foreach ($rows as $r) {
            $n = (int)$r['students'];
            $sba += min((int)$r['sba_done'], $n);
            $exam += min((int)$r['exam_done'], $n);
            $all += $n;
            if ($n > 0 && ((int)$r['sba_done'] < $n || (int)$r['exam_done'] < $n)) $open++;
        }
        return 'Score entry: SBA ' . self::pct($sba, $all) . '% · Exams ' . self::pct($exam, $all) . "% · {$open} subject" . ($open === 1 ? '' : 's') . ' not finished (send /progress)';
    }

    public static function deployText(): string {
        $e        = fn($s) => Telegram::e((string)$s);
        $problems = self::problems();
        $out  = "🚀 <b>New version is live</b> — " . $e(Telegram::siteName()) . "\n";
        $out .= $e(self::liveVersion() ?: 'version unknown') . "\n";
        if (!$problems) {
            $out .= "✅ System Check: everything is in place.";
        } else {
            $out .= "⚠️ <b>System Check found " . count($problems) . ' problem' . (count($problems) === 1 ? '' : 's') . "</b>\n";
            foreach ($problems as $p) $out .= '• ' . $e($p) . "\n";
            $out = rtrim($out);
        }
        return $out;
    }

    public static function dailyText(): string {
        $e        = fn($s) => Telegram::e((string)$s);
        $problems = self::problems();
        $errors   = self::errorsSince(time() - 86400);

        $out  = '☀️ <b>Good morning</b> — ' . $e(Telegram::siteName()) . ', ' . Telegram::time(time(), 'l j M') . "\n\n";
        $out .= $problems
            ? '⚠️ System Check: ' . count($problems) . ' problem' . (count($problems) === 1 ? '' : 's') . " — send /status\n"
            : "✅ System Check: everything is in place\n";
        $out .= $errors
            ? '🧯 Errors in the last 24 hours: <b>' . count($errors) . "</b> — send /errors\n"
            : "🧯 No errors in the last 24 hours\n";
        if (class_exists('Activity', false)) {
            $out .= '🟣 ' . $e(Activity::summaryLine(time() - 86400)) . "\n";
        }
        $out .= '📊 ' . $e(self::progressLine());
        return $out;
    }

    private static function firstName(string $full): string {
        $parts = preg_split('/\s+/', trim($full));
        return $parts[0] ?? $full;
    }
}
