<?php
/**
 * System Check Controller (admin)
 *
 * Run after uploading changes to the server. Lists anything missing that would
 * break a page — the three kinds of fault seen in the live error log:
 *   - a code file not uploaded (Guard.php, Oct 2026; the Speed Tests &
 *     Mocks controllers, Nov 2026),
 *   - a database update not run (student_promotions.from_class_id, Sep 2026),
 *   - plus the most recent fatal errors, so nobody has to dig in cPanel.
 */

class SystemCheckController {

    /** Files every install needs besides route controllers/templates and core helpers. */
    private const EXTRA_FILES = [
        'private/config/app.php'                   => 'Settings',
        'private/config/database.php'              => 'Database connection',
        'private/src/Engine/GradingEngine.php'     => 'Grades and positions',
        'private/src/Helpers/ResultCalculator.php' => 'Report card totals',
        'private/src/Helpers/RemarkBank.php'       => 'Quick remarks (both remark pages)',
        'private/src/Helpers/ErrorHandler.php'     => 'Clear error messages instead of blank pages',
        'templates/layout/header.php'              => 'Page layout',
        'templates/layout/sidebar.php'             => 'Page layout',
        'templates/layout/footer.php'              => 'Page layout',
        'templates/layout/remarks_ui.php'          => 'Quick-remark picker (both remark pages)',
        'assets/css/app.css'                       => 'Styles',
        'assets/js/app.js'                         => 'Scripts',
        'assets/css/remarks.css'                   => 'Remark pages styles',
        'assets/js/remarks.js'                     => 'Remark pages autosave and picker',
    ];

    /** Routes that legitimately have no template file. */
    private const NO_TEMPLATE = ['/logout', '/debug'];

    public function handle(): void {
        Session::requireRole('admin');

        global $checkFiles, $checkDb, $checkServer, $recentErrors, $errorLogPath;
        $checkFiles   = $this->files();
        $checkDb      = $this->database();
        $checkServer  = $this->server();
        [$errorLogPath, $recentErrors] = $this->recentErrors();
    }

    /** @return array<int, array{path: string, purpose: string, ok: bool}> */
    private function files(): array {
        global $routes, $coreHelpers;
        $want = [];

        foreach ($coreHelpers ?? [] as $helper) {
            $want["private/src/Helpers/{$helper}.php"] = 'Core helper (every page)';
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
        // Problems first, then alphabetical
        usort($out, fn($a, $b) => [$a['ok'], $a['path']] <=> [$b['ok'], $b['path']]);
        return $out;
    }

    /** @return array<int, array{label: string, ok: ?bool, fix: string}> */
    private function database(): array {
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
            } catch (Throwable $e) {
                $ok = null;   // could not tell
            }
            $out[] = ['label' => $label, 'ok' => $ok, 'fix' => $fix];
        }
        return $out;
    }

    /** @return array<int, array{label: string, value: string, ok: bool}> */
    private function server(): array {
        // Written by .cpanel.yml on every Git deploy
        $deployFile = PRIVATE_PATH . '/deployed.txt';
        $deployed   = is_readable($deployFile) ? trim((string)file_get_contents($deployFile)) : '';

        return [
            ['label' => 'Live version', 'value' => $deployed !== '' ? $deployed : 'Not deployed from Git yet (files uploaded by hand)', 'ok' => true],
            ['label' => 'PHP version', 'value' => PHP_VERSION, 'ok' => version_compare(PHP_VERSION, '8.1.0', '>=')],
            ['label' => 'PDO MySQL extension', 'value' => extension_loaded('pdo_mysql') ? 'Installed' : 'Missing', 'ok' => extension_loaded('pdo_mysql')],
            ['label' => 'Multibyte text (mbstring)', 'value' => extension_loaded('mbstring') ? 'Installed' : 'Missing', 'ok' => extension_loaded('mbstring')],
        ];
    }

    /**
     * Last fatal errors from PHP's error log, newest first.
     * @return array{0: ?string, 1: array<int, string>}
     */
    private function recentErrors(): array {
        $path = (string)ini_get('error_log');
        if ($path === '') return [null, []];
        if (!preg_match('#^([a-zA-Z]:)?[\\\\/]#', $path)) {
            $path = ROOT_PATH . '/' . $path;      // relative to the site folder (cPanel default)
        }
        if (!is_readable($path)) return [$path, []];

        // Read only the end of the file — logs can be large
        $size = (int)filesize($path);
        $fh   = fopen($path, 'rb');
        if (!$fh) return [$path, []];
        fseek($fh, max(0, $size - 200000));
        $tail = (string)stream_get_contents($fh);
        fclose($fh);

        $lines = array_filter(
            preg_split('/\R/', $tail),
            fn($l) => str_contains($l, 'PHP Fatal error') || str_contains($l, '[SBA-ERROR')
        );
        return [$path, array_slice(array_reverse(array_values($lines)), 0, 15)];
    }
}
