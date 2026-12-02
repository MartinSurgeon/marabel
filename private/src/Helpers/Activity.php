<?php
/**
 * Activity — notes every save (POST), log-in and log-out for the Telegram
 * activity digest, then groups them into one readable message.
 *
 * Recorded: when, who, which page, what kind of action (form action or field
 * name) and the class/subject it concerned. Never the values typed — no
 * scores, remarks or passwords. Only recorded while the "Every action" alert
 * is switched on. Stored in private/data/activity.log (one JSON line each).
 */

class Activity {

    /** Background requests that are not a person doing something. */
    private const IGNORE = ['/telegram/webhook', '/admin/notifications/read', '/admin/notifications/read-all'];

    private const LOGIN_PAGES = ['/login', '/otp'];

    private const PAGES = [
        '/login' => 'Log in', '/otp' => 'Log in', '/logout' => 'Log out',
        '/forgot-password' => 'Password reset', '/forgot-password/verify' => 'Password reset', '/forgot-password/reset' => 'Password reset',
        '/profile/password' => 'Change password',
        '/teacher/scores' => 'Score entry', '/teacher/class' => 'Class remarks & attendance',
        '/teacher/assessments' => 'Speed test & mock scores', '/teacher/import' => 'Import scores',
        '/teacher/export-scores' => 'Export scores', '/teacher/reports' => 'Report cards',
        '/admin/remarks' => 'Headteacher remarks', '/admin/students' => 'Students', '/admin/import' => 'Import students',
        '/admin/teachers' => 'Teachers', '/admin/classes' => 'Classes', '/admin/subjects' => 'Subjects',
        '/admin/years' => 'Years & terms', '/admin/terms' => 'Years & terms', '/admin/transition' => 'Session transition',
        '/admin/publish' => 'Publish results', '/admin/settings' => 'School settings', '/admin/sms' => 'SMS',
        '/admin/promotions' => 'Promotions', '/admin/assessments' => 'Speed tests & mocks setup',
        '/admin/telegram' => 'Telegram alerts', '/admin/export' => 'Export', '/admin/system-check' => 'System Check',
    ];

    /** Autosave field names → what a person would call them. */
    private const FIELDS = [
        'class_test' => 'SBA score', 'group_work' => 'SBA score', 'project' => 'SBA score', 'individual_test' => 'SBA score',
        'raw_score' => 'exam score', 'teacher_remark' => "class teacher's remark", 'headmaster_remark' => "headteacher's comment",
        'days_present' => 'attendance', 'save_predefined' => 'saved quick remark', 'conduct' => 'conduct',
        'attitude' => 'attitude', 'interest' => 'interest',
    ];

    /** Form actions whose name does not read well on its own. */
    private const ACTIONS = [
        'alerts' => 'changed alert choices', 'link_code' => 'made a phone link code', 'summary_now' => 'sent the morning summary',
        'reconnect' => 'reconnected the bot', 'promote_auto' => 'promoted automatically', 'check_delivery' => 'checked SMS delivery',
        'year_transition' => 'started the new year', 'term_transition' => 'started the next term', 'branding' => 'changed school details',
    ];

    /** What a save means on pages whose autosave sends no field name. */
    private const PAGE_DEFAULT = [
        '/teacher/assessments' => 'score',
        '/profile/password'    => 'changed password',
    ];

    private const VERBS = [
        'store' => 'saved', 'save' => 'saved', 'update' => 'updated', 'edit' => 'edited', 'delete' => 'deleted',
        'remove' => 'removed', 'create' => 'created', 'add' => 'added', 'link' => 'linked', 'unlink' => 'unlinked',
        'assign' => 'assigned', 'unassign' => 'unassigned', 'activate' => 'activated', 'deactivate' => 'deactivated',
        'lock' => 'locked', 'unlock' => 'unlocked', 'publish' => 'published', 'unpublish' => 'unpublished',
        'import' => 'imported', 'send' => 'sent', 'status' => 'changed status of', 'reset' => 'reset',
        'toggle' => 'changed', 'promote' => 'promoted', 'upload' => 'uploaded', 'connect' => 'connected',
        'disconnect' => 'disconnected', 'test' => 'tested', 'generate' => 'generated', 'approve' => 'approved',
    ];

    private const ROTATE_BYTES = 2_000_000;
    private const MAX_BYTES    = 5_000_000;

    // ── Recording ───────────────────────────────────────────────────

    /** Called by index.php before the page runs; writes the line when the request ends. */
    public static function watch(string $uri, string $method): void {
        if ($method !== 'POST' && $uri !== '/logout') return;
        if (in_array($uri, self::IGNORE, true)) return;
        if (!class_exists('Telegram', false) || !Telegram::wants('activity')) return;

        $before = self::currentUser();
        $entry  = [
            't'     => time(),
            'path'  => $uri,
            'act'   => self::clip($_POST['_action'] ?? $_POST['action'] ?? $_POST['type'] ?? null),
            'field' => self::clip($_POST['field'] ?? null),
            'cs'    => self::id($_POST['class_subject_id'] ?? ($uri === '/teacher/scores' ? ($_GET['id'] ?? null) : null)),
            'class' => self::id($_POST['class_id'] ?? $_GET['class_id'] ?? ($uri === '/teacher/class' ? ($_GET['id'] ?? null) : null) ?? $_POST['current_class_id'] ?? null),
        ];
        if (in_array($uri, self::LOGIN_PAGES, true)) {
            $entry['login_as'] = self::clip($_POST['email'] ?? $_POST['phone'] ?? $_POST['student_id'] ?? null);
        }

        register_shutdown_function(function () use ($entry, $before) {
            try {
                $after = self::currentUser();
                $user  = $after['id'] ? $after : $before;
                $entry['uid']  = $user['id'];
                $entry['name'] = $user['name'];
                $entry['role'] = $user['role'];

                $code = http_response_code();
                $err  = error_get_last();
                $entry['ok'] = !(is_int($code) && $code >= 400)
                            && !($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true));

                if (in_array($entry['path'], self::LOGIN_PAGES, true)) {
                    if ($after['id']) {
                        $entry['kind'] = 'login';
                    } elseif (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['otp_phone'])) {
                        $entry['kind'] = 'code_sent';       // parent asked for a login code
                    } else {
                        $entry['kind'] = 'login_failed';
                    }
                } elseif ($entry['path'] === '/logout') {
                    if (!$before['id']) return;
                    $entry['kind'] = 'logout';
                } else {
                    if (!$user['id'] && !str_starts_with($entry['path'], '/forgot-password')) return;
                    $entry['kind'] = 'action';
                }
                self::append($entry);
            } catch (Throwable $e) {
                error_log('Activity not recorded: ' . $e->getMessage());
            }
        });
    }

    private static function currentUser(): array {
        if (session_status() !== PHP_SESSION_ACTIVE) return ['id' => null, 'name' => null, 'role' => null];
        return [
            'id'   => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
            'name' => $_SESSION['user_name'] ?? null,
            'role' => $_SESSION['user_role'] ?? null,
        ];
    }

    private static function clip(mixed $v): ?string {
        if (!is_scalar($v) || $v === '') return null;
        return mb_substr(preg_replace('/[\x00-\x1F]/', '', (string)$v), 0, 60);
    }

    private static function id(mixed $v): ?int {
        return (is_scalar($v) && ctype_digit((string)$v) && (int)$v > 0) ? (int)$v : null;
    }

    private static function file(): string {
        return Telegram::dataDir() . '/activity.log';
    }

    private static function append(array $entry): void {
        $file = self::file();
        if (is_file($file) && filesize($file) > self::MAX_BYTES) {
            @file_put_contents($file, '', LOCK_EX);    // cron is not running: start over rather than fill the disk
            Telegram::updateState(function (array &$st) { $st['activity_offset'] = 0; });
        }
        @file_put_contents($file, json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
        @chmod($file, 0600);
    }

    // ── Reading ─────────────────────────────────────────────────────

    /** @return array{0: array<int, array>, 1: int} entries from $offset, and the new offset */
    private static function readFrom(int $offset): array {
        $file = self::file();
        if (!is_file($file)) return [[], 0];
        $size = (int)filesize($file);
        if ($offset > $size) $offset = 0;          // the file was started over
        $fh = fopen($file, 'rb');
        if (!$fh) return [[], $offset];
        fseek($fh, $offset);
        $raw = (string)stream_get_contents($fh);
        fclose($fh);

        // Only whole lines: a line being written right now is read next time
        $end = strrpos($raw, "\n");
        if ($end === false) return [[], $offset];
        $raw = substr($raw, 0, $end + 1);

        $entries = [];
        foreach (explode("\n", $raw) as $line) {
            $e = json_decode($line, true);
            if (is_array($e)) $entries[] = $e;
        }
        return [$entries, $offset + strlen($raw)];
    }

    /** @return array<int, array> entries since a time (reads the end of the file only) */
    private static function since(int $since): array {
        $file = self::file();
        if (!is_file($file)) return [];
        $size = (int)filesize($file);
        [$entries] = self::readFrom(max(0, $size - 1_000_000));
        return array_values(array_filter($entries, fn($e) => ($e['t'] ?? 0) >= $since));
    }

    // ── Digest ──────────────────────────────────────────────────────

    /** Send everything recorded since the last digest (run by the cron job). */
    public static function sendDigest(): int {
        $state  = Telegram::state();
        [$entries, $newOffset] = self::readFrom((int)($state['activity_offset'] ?? 0));
        if (!$entries) {
            self::saveOffset($newOffset);
            return 0;
        }

        $first = (int)($entries[0]['t'] ?? time());
        $last  = (int)(end($entries)['t'] ?? time());
        $title = '🟣 <b>Activity</b> ' . Telegram::time($first, 'H:i') . '–' . Telegram::time($last, 'H:i')
               . (Telegram::time($first, 'Ymd') !== Telegram::time(time(), 'Ymd') ? ' (' . Telegram::time($first, 'd M') . ')' : '');

        $sent = Telegram::broadcast(self::render($title, $entries));
        if ($sent > 0) self::saveOffset($newOffset);
        return $sent;
    }

    private static function saveOffset(int $offset): void {
        $file = self::file();
        Telegram::updateState(function (array &$st) use ($offset, $file) {
            // Start the file over once everything in it has been sent
            if (is_file($file) && $offset >= (int)filesize($file) && $offset > self::ROTATE_BYTES) {
                @file_put_contents($file, '', LOCK_EX);
                $offset = 0;
            }
            $st['activity_offset'] = $offset;
        });
    }

    /** /activity command: the last hour. */
    public static function recentText(int $seconds = 3600): string {
        $entries = self::since(time() - $seconds);
        if (!class_exists('Telegram', false) || !Telegram::wants('activity')) {
            $note = "\n<i>Recording is off: switch on “Every action” in Admin → Telegram Alerts.</i>";
        } else {
            $note = '';
        }
        if (!$entries) return "🟣 <b>Activity in the last hour</b>\nNothing recorded." . $note;
        return self::render('🟣 <b>Activity in the last hour</b>', $entries) . $note;
    }

    /** One line for the morning summary. */
    public static function summaryLine(int $since): string {
        $entries = self::since($since);
        if (!$entries) return 'Activity in the last 24 hours: nothing recorded.';
        $people = $actions = $logins = $failed = 0;
        $seen = [];
        foreach ($entries as $e) {
            if (!empty($e['uid'])) $seen[$e['uid']] = true;
            match ($e['kind'] ?? 'action') {
                'login' => $logins++,
                'login_failed' => $failed++,
                'action' => $actions++,
                default => null,
            };
        }
        $people = count($seen);
        $n = fn(int $count, string $one, string $many) => $count . ' ' . ($count === 1 ? $one : $many);
        return 'Activity in the last 24 hours: ' . $n($actions, 'save', 'saves') . ' by ' . $n($people, 'person', 'people')
             . ', ' . $n($logins, 'log-in', 'log-ins') . ($failed ? ', ' . $n($failed, 'failed log-in', 'failed log-ins') : '') . '.';
    }

    /** Group entries by person, then page and action, into one message. */
    private static function render(string $title, array $entries): string {
        $names = self::contextNames($entries);
        $people = $logins = $logouts = $failed = $codes = [];

        foreach ($entries as $e) {
            $who = ($e['name'] ?? '') !== '' ? $e['name'] : 'Unknown user';
            $tag = $who . (!empty($e['role']) ? " ({$e['role']})" : '');
            switch ($e['kind'] ?? 'action') {
                case 'login':        $logins[$tag] = true; break;
                case 'logout':       $logouts[$tag] = true; break;
                case 'login_failed': $failed[$e['login_as'] ?? 'unknown'] = ($failed[$e['login_as'] ?? 'unknown'] ?? 0) + 1; break;
                case 'code_sent':    $codes[$e['login_as'] ?? 'unknown'] = true; break;
                default:
                    $page    = self::PAGES[$e['path']] ?? $e['path'];
                    $context = !empty($e['cs']) ? ($names['cs'][$e['cs']] ?? '') : (!empty($e['class']) ? ($names['class'][$e['class']] ?? '') : '');
                    $label   = self::label($e) . (($e['ok'] ?? true) ? '' : ' (failed)');
                    $key     = $page . ($context !== '' ? " — {$context}" : '');
                    $people[$tag][$key][$label] = ($people[$tag][$key][$label] ?? 0) + 1;
            }
        }

        $e = fn($s) => Telegram::e((string)$s);
        $out = $title . "\n";
        foreach ($people as $tag => $pages) {
            $out .= "\n👤 <b>" . $e($tag) . "</b>\n";
            foreach ($pages as $page => $labels) {
                $parts = [];
                foreach ($labels as $label => $n) $parts[] = $label . ($n > 1 ? " ×{$n}" : '');
                $out .= '• ' . $e($page) . ': ' . $e(implode(', ', $parts)) . "\n";
            }
        }
        if ($logins)  $out .= "\n🔑 Logged in: " . $e(implode(', ', array_keys($logins))) . "\n";
        if ($logouts) $out .= '🚪 Logged out: ' . $e(implode(', ', array_keys($logouts))) . "\n";
        if ($codes)   $out .= '📲 Parent log-in codes sent to: ' . $e(implode(', ', array_keys($codes))) . "\n";
        if ($failed) {
            $parts = [];
            foreach ($failed as $as => $n) $parts[] = $as . ($n > 1 ? " ×{$n}" : '');
            $out .= '⚠️ <b>Failed log-ins:</b> ' . $e(implode(', ', $parts)) . "\n";
        }
        return rtrim($out);
    }

    /** What one entry did, in plain words. */
    private static function label(array $e): string {
        if (!empty($e['field'])) {
            return self::FIELDS[$e['field']] ?? str_replace('_', ' ', $e['field']);
        }
        if (!empty($e['act'])) {
            if (isset(self::ACTIONS[$e['act']])) return self::ACTIONS[$e['act']];
            $words = explode('_', strtolower($e['act']));
            foreach ($words as $i => $w) {
                if (isset(self::VERBS[$w])) {
                    unset($words[$i]);
                    return trim(self::VERBS[$w] . ' ' . implode(' ', $words));
                }
            }
            return str_replace('_', ' ', $e['act']);
        }
        return self::PAGE_DEFAULT[$e['path'] ?? ''] ?? 'saved';
    }

    /** Class and subject names for the ids in these entries (one query each). */
    private static function contextNames(array $entries): array {
        $cs = $class = [];
        foreach ($entries as $e) {
            if (!empty($e['cs'])) $cs[(int)$e['cs']] = true;
            if (!empty($e['class'])) $class[(int)$e['class']] = true;
        }
        $names = ['cs' => [], 'class' => []];
        try {
            if ($cs) {
                $ids = array_keys($cs);
                foreach (DB::query(
                    "SELECT cs.id, c.class_name, c.section, s.subject_name FROM class_subjects cs
                     JOIN classes c ON c.id = cs.class_id JOIN subjects s ON s.id = cs.subject_id
                     WHERE cs.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")", $ids) as $r) {
                    $names['cs'][(int)$r['id']] = trim($r['class_name'] . ' ' . ($r['section'] ?? '')) . ' · ' . $r['subject_name'];
                }
            }
            if ($class) {
                $ids = array_keys($class);
                foreach (DB::query(
                    "SELECT id, class_name, section FROM classes WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")", $ids) as $r) {
                    $names['class'][(int)$r['id']] = trim($r['class_name'] . ' ' . ($r['section'] ?? ''));
                }
            }
        } catch (Throwable $e) {
            // Database down: send the digest without class names
        }
        return $names;
    }
}
