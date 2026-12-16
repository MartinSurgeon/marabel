<?php
/**
 * Session Transition — start the next term, or close the year and start the next one.
 *
 * Nothing changes until the admin presses Start. Before that the page shows a
 * plan built from the database: checks (what must be fixed first, what to look
 * at) and what will happen, with real numbers. The plan is built again when the
 * form is sent, so the server never acts on a page that has gone out of date
 * (a second tab, the back button, a double click).
 */

require_once __DIR__ . '/../Helpers/SchoolCalendar.php';

class TransitionController {

    public function handle(): void {
        Session::requireRole('admin');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!CSRF::verify()) {
                Session::flash('error', 'Your session expired. Reload the page and try again.');
                $this->redirect();
            }
            match ($_POST['_action'] ?? '') {
                'term_transition' => $this->startTerm(),
                'year_transition' => $this->startYear(),
                default           => $this->redirect(),
            };
        }

        global $transition;
        $current = SchoolCalendar::current();
        $term    = $current ? $this->termPlan($current) : null;
        $year    = $current ? $this->yearPlan($current) : null;

        $task = $_GET['task'] ?? '';
        if (!in_array($task, ['term', 'year'], true)) {
            $task = (!$term || $term['last']) ? 'year' : 'term';
        }

        $transition = [
            'current'     => $current,
            'term'        => $term,
            'year'        => $year,
            'task'        => $task,
            'recommended' => (!$term || $term['last']) ? 'year' : 'term',
            'history'     => $this->history(),
        ];
    }

    // ── Plans ──────────────────────────────────────────────────────────

    /** Moving from the current term to the next one in the same year. */
    private function termPlan(array $cur): array {
        $nextNo = (int)$cur['term_number'] + 1;
        $plan = [
            'source' => $cur, 'target' => null, 'next_number' => $nextNo,
            'last' => $nextNo > 3, 'checks' => [], 'effects' => [], 'blocked' => false, 'copy' => 0,
        ];
        if ($plan['last']) {
            $plan['blocked'] = true;
            return $plan;
        }

        $target = DB::queryOne(
            "SELECT * FROM terms WHERE academic_year_id = ? AND term_number = ?",
            [$cur['academic_year_id'], $nextNo]
        );
        $plan['target'] = $target;
        $year = $cur['year_name'];

        // 1. The next term exists (and has dates)
        if (!$target) {
            $plan['checks'][] = $this->check('block', "Term {$nextNo} isn't set up yet",
                "Add Term {$nextNo} to {$year} first. It takes a minute.",
                "Set up Term {$nextNo}", "/admin/years?add_term={$cur['academic_year_id']}&n={$nextNo}&return=term");
        } elseif (empty($target['start_date']) || empty($target['end_date'])) {
            $plan['checks'][] = $this->check('warn', "{$target['name']} has no dates yet",
                'Add its start and end dates so the dashboard and report cards show them. You can do this later.',
                'Add dates', "/admin/years?edit_term={$target['id']}&return=term");
        } else {
            $plan['checks'][] = $this->check('ok', "{$target['name']} is set up",
                SchoolCalendar::range($target['start_date'], $target['end_date']));
        }

        // 2. This term's results are published
        $plan['checks'][] = $this->publishCheck($cur);

        // What happens
        if ($target) {
            $copy = (int)DB::queryValue(
                "SELECT COUNT(*) FROM class_subjects cs
                 WHERE cs.term_id = ?
                   AND NOT EXISTS (SELECT 1 FROM class_subjects x
                                   WHERE x.term_id = ? AND x.class_id = cs.class_id AND x.subject_id = cs.subject_id)",
                [$cur['id'], $target['id']]
            );
            $kept = (int)DB::queryValue("SELECT COUNT(*) FROM class_subjects WHERE term_id = ?", [$target['id']]);
            $plan['copy'] = $copy;

            $plan['effects'][] = "<strong>{$this->e($target['name'])}</strong> becomes the current term. Score entry, report cards and the dashboard move to it for everyone.";
            $plan['effects'][] = $copy > 0
                ? '<strong>' . SchoolCalendar::plural($copy, 'subject teacher') . "</strong> " . ($copy === 1 ? 'is' : 'are') . " copied from {$this->e($cur['name'])}, so teachers keep their classes."
                    . ($kept > 0 ? ' ' . SchoolCalendar::plural($kept, 'assignment') . " already in {$this->e($target['name'])} " . ($kept === 1 ? 'stays' : 'stay') . ' as ' . ($kept === 1 ? 'it is' : 'they are') . '.' : '')
                : "No subject teachers need copying.";
            $plan['effects'][] = "{$this->e($cur['name'])} scores, report cards and attendance stay as they are. Nothing is deleted.";
        }

        $plan['blocked'] = $this->blocked($plan['checks']);
        return $plan;
    }

    /** Closing the current year and starting Term 1 of the next one. */
    private function yearPlan(array $cur): array {
        $srcId   = (int)$cur['academic_year_id'];
        $srcName = $cur['year_name'];
        $target  = DB::queryOne("SELECT * FROM academic_years WHERE year_name > ? ORDER BY year_name ASC LIMIT 1", [$srcName]);
        $tTerm   = $target ? DB::queryOne("SELECT * FROM terms WHERE academic_year_id = ? AND term_number = 1", [$target['id']]) : null;
        $nextName = $target['year_name'] ?? (SchoolCalendar::nextYearName($srcName) ?: 'the next year');

        $plan = [
            'source' => $cur, 'target' => $target, 'target_term' => $tTerm, 'next_name' => $nextName,
            'checks' => [], 'effects' => [], 'blocked' => false,
        ];

        // 1. The next year and its Term 1 exist
        if (!$target) {
            $plan['checks'][] = $this->check('block', "{$nextName} isn't set up yet",
                "Create the new academic year first. Its classes and terms can be added in the same step.",
                "Set up {$nextName}", '/admin/years?add_year=' . rawurlencode($nextName) . '&return=year');
        } elseif (!$tTerm) {
            $plan['checks'][] = $this->check('block', "{$nextName} has no Term 1 yet",
                "Add Term 1 to {$nextName}. The school starts the new year in it.",
                'Set up Term 1', "/admin/years?add_term={$target['id']}&n=1&return=year");
        } else {
            $when = SchoolCalendar::range($tTerm['start_date'], $tTerm['end_date']);
            $plan['checks'][] = $this->check('ok', "{$nextName} is set up",
                $when !== '' ? "{$tTerm['name']}: {$when}" : "{$tTerm['name']} has no dates yet. You can add them later.");
        }

        // 2. Every student has a promotion decision (promoted, repeating or graduating)
        $undecided = DB::queryOne(
            "SELECT COUNT(*) AS students, COUNT(DISTINCT current_class_id) AS classes
             FROM students WHERE academic_year_id = ? AND status = 'active'",
            [$srcId]
        );
        $decisions = $this->decisions($srcId);
        $left = (int)$undecided['students'];
        if ($left > 0) {
            $plan['checks'][] = $this->check('block',
                SchoolCalendar::plural($left, 'student') . ' ' . ($left === 1 ? "doesn't" : "don't") . ' have a promotion decision',
                'They are in ' . SchoolCalendar::plural((int)$undecided['classes'], 'class', 'classes') . '. Give every student a result (promoted, repeating or graduating) before closing the year, or they stay behind in ' . $srcName . '.',
                'Open Promotions', "/admin/promotions?year_id={$srcId}");
        } elseif ($decisions['total'] > 0) {
            $plan['checks'][] = $this->check('ok', 'Every student has a promotion decision',
                SchoolCalendar::listing([
                    $decisions['promoted'] ? SchoolCalendar::n($decisions['promoted']) . ' promoted' : '',
                    $decisions['repeated'] ? SchoolCalendar::n($decisions['repeated']) . ' repeating' : '',
                    $decisions['graduated'] ? SchoolCalendar::n($decisions['graduated']) . ' graduating' : '',
                ]) . '.');
        } else {
            $plan['checks'][] = $this->check('ok', "No students to promote", "{$srcName} has no students on roll.");
        }

        // 3. This term's results are published
        $plan['checks'][] = $this->publishCheck($cur);

        // 4. Closing the year early?
        $lastNo = (int)DB::queryValue("SELECT MAX(term_number) FROM terms WHERE academic_year_id = ?", [$srcId]);
        if ((int)$cur['term_number'] < max(3, $lastNo)) {
            $plan['checks'][] = $this->check('warn', "{$srcName} is only in {$cur['name']}",
                'A school year normally closes after Term 3. Make sure you mean to close it now.');
        }

        // What happens
        if ($target) {
            $classes = DB::queryOne(
                "SELECT COUNT(*) AS total,
                        SUM(EXISTS (SELECT 1 FROM classes n
                                    WHERE n.academic_year_id = ? AND n.class_name = c.class_name
                                      AND IFNULL(n.section, '') = IFNULL(c.section, ''))) AS ready
                 FROM classes c WHERE c.academic_year_id = ?",
                [$target['id'], $srcId]
            );
            $total = (int)$classes['total'];
            $new   = $total - (int)$classes['ready'];
            if ($total > 0) {
                $plan['effects'][] = '<strong>' . SchoolCalendar::plural($total, 'class', 'classes') . "</strong> carry on into {$this->e($nextName)}"
                    . ($new > 0 ? ' (' . SchoolCalendar::n($new) . ' ' . ($new === 1 ? 'is' : 'are') . ' created now)' : ' (already set up)')
                    . ', with their form teachers.';
            }

            $srcTerm = $this->assignmentSource($cur);
            if ($tTerm && $srcTerm) {
                $copy = (int)DB::queryValue(
                    "SELECT COUNT(*) FROM class_subjects cs
                     JOIN classes c ON c.id = cs.class_id
                     WHERE cs.term_id = ?
                       AND NOT EXISTS (SELECT 1 FROM class_subjects x
                                       JOIN classes n ON n.id = x.class_id
                                       WHERE x.term_id = ? AND x.subject_id = cs.subject_id
                                         AND n.class_name = c.class_name AND IFNULL(n.section, '') = IFNULL(c.section, ''))",
                    [$srcTerm['id'], $tTerm['id']]
                );
                if ($copy > 0) {
                    $plan['effects'][] = '<strong>' . SchoolCalendar::plural($copy, 'subject teacher') . '</strong> ' . ($copy === 1 ? 'is' : 'are')
                        . " copied from {$this->e($srcTerm['name'])} to {$this->e($nextName)} · {$this->e($tTerm['name'])}.";
                }
            }

            $moving = $decisions['promoted'] + $decisions['repeated'];
            if ($moving > 0) {
                $plan['effects'][] = '<strong>' . SchoolCalendar::plural($moving, 'student') . "</strong> start {$this->e($nextName)} in the classes chosen in Promotions"
                    . ($decisions['graduated'] ? '. ' . SchoolCalendar::plural($decisions['graduated'], 'graduate') . ' stay in the records.' : '.');
            }
            if ($tTerm) {
                $plan['effects'][] = "<strong>{$this->e($nextName)} · {$this->e($tTerm['name'])}</strong> becomes the current term for everyone.";
            }
            $plan['effects'][] = "{$this->e($srcName)} scores and report cards stay available. Nothing is deleted.";
        }

        $plan['blocked'] = $this->blocked($plan['checks']);
        return $plan;
    }

    /** Are this term's results published for every class that had subjects? */
    private function publishCheck(array $cur): array {
        $row = DB::queryOne(
            "SELECT COUNT(DISTINCT cs.class_id) AS total,
                    COUNT(DISTINCT rcl.class_id) AS published
             FROM class_subjects cs
             JOIN classes c ON c.id = cs.class_id AND c.academic_year_id = ?
             LEFT JOIN report_card_locks rcl ON rcl.class_id = cs.class_id AND rcl.term_id = cs.term_id AND rcl.is_published = 1
             WHERE cs.term_id = ?",
            [$cur['academic_year_id'], $cur['id']]
        );
        $total = (int)$row['total'];
        $done  = (int)$row['published'];
        $name  = $cur['name'];

        if ($total === 0) {
            return $this->check('ok', "Nothing to publish for {$name}", 'No subjects were assigned this term.');
        }
        if ($done >= $total) {
            return $this->check('ok', "{$name} results are published", 'All ' . SchoolCalendar::plural($total, 'class', 'classes') . '.');
        }
        return $this->check('warn', "{$name} results are published for {$done} of " . SchoolCalendar::plural($total, 'class', 'classes'),
            "After the switch, teachers can't enter {$name} scores and Publish Results moves on. To finish {$name} later you would have to make it current again.",
            'Open Publish Results', '/admin/publish');
    }

    /** Latest promotion decision per student for a year, counted. */
    private function decisions(int $yearId): array {
        $rows = DB::query(
            "SELECT sp.student_id, sp.promotion_status, sp.next_class_name
             FROM student_promotions sp
             WHERE sp.academic_year_id = ? AND sp.promotion_status IN ('promoted','repeated')
             ORDER BY sp.set_at, sp.id",
            [$yearId]
        );
        $latest = [];
        foreach ($rows as $r) $latest[$r['student_id']] = $r;

        $out = ['promoted' => 0, 'repeated' => 0, 'graduated' => 0, 'total' => count($latest)];
        foreach ($latest as $r) {
            if ($r['promotion_status'] === 'repeated')        $out['repeated']++;
            elseif ($r['next_class_name'] === 'Graduated')    $out['graduated']++;
            else                                              $out['promoted']++;
        }
        return $out;
    }

    /**
     * The term whose subject teachers carry into the new year: the current term,
     * or the latest term of the same year that has any (never another year's).
     */
    private function assignmentSource(array $cur): ?array {
        $has = (int)DB::queryValue("SELECT COUNT(*) FROM class_subjects WHERE term_id = ?", [$cur['id']]);
        if ($has > 0) return $cur;
        return DB::queryOne(
            "SELECT t.* FROM terms t
             WHERE t.academic_year_id = ? AND EXISTS (SELECT 1 FROM class_subjects cs WHERE cs.term_id = t.id)
             ORDER BY t.term_number DESC LIMIT 1",
            [$cur['academic_year_id']]
        );
    }

    private function check(string $state, string $title, string $text = '', string $label = '', string $href = ''): array {
        return ['state' => $state, 'title' => $title, 'text' => $text, 'label' => $label, 'href' => $href];
    }

    private function blocked(array $checks): bool {
        foreach ($checks as $c) if ($c['state'] === 'block') return true;
        return false;
    }

    /** Recent changes of the current term, newest first. */
    private function history(): array {
        $rows = DB::query(
            "SELECT a.action, a.new_value, a.created_at, u.full_name
             FROM audit_log a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.action IN ('term_transition','year_transition','term_activate','year_activate')
             ORDER BY a.id DESC LIMIT 5"
        );
        $out = [];
        foreach ($rows as $r) {
            $new   = json_decode((string)$r['new_value'], true) ?: [];
            $label = $new['label'] ?? '';
            $out[] = [
                'what' => match ($r['action']) {
                    'term_transition' => $label ? "Started {$label}" : 'Started the next term',
                    'year_transition' => $label ? "Started {$label}" : 'Started a new academic year',
                    default           => $label ? "Made {$label} current" : 'Changed the current term',
                },
                'who'  => $r['full_name'] ?: 'Someone',
                'when' => $r['created_at'],
            ];
        }
        return $out;
    }

    // ── Actions ────────────────────────────────────────────────────────

    /** Term-to-term: copy subject teachers to the next term and make it current. */
    private function startTerm(): void {
        $cur = SchoolCalendar::current();
        if (!$cur) $this->fail('There is no current term. Make a term current in Academic Years & Terms first.');

        // Sent twice, or from a page opened before someone else moved on
        if ((int)($_POST['source_term_id'] ?? 0) !== (int)$cur['id']) {
            Session::flash('info', "Nothing changed: {$cur['name']} · {$cur['year_name']} is already the current term.");
            $this->redirect();
        }

        $plan   = $this->termPlan($cur);
        $target = $plan['target'];
        if ($plan['last']) $this->fail("{$cur['name']} is the last term of {$cur['year_name']}. Start the new academic year instead.", 'year');
        if ($plan['blocked'] || !$target) $this->fail($this->firstBlock($plan) . '. Fix it, then start the term.');
        if ((int)($_POST['target_term_id'] ?? 0) !== (int)$target['id']) {
            $this->fail('The calendar changed while this page was open. Check the details below and try again.');
        }

        DB::beginTransaction();
        try {
            $copied = $this->copyAssignments((int)$cur['id'], (int)$target['id']);
            $this->makeCurrent((int)$target['id'], (int)$cur['academic_year_id']);

            $label = "{$target['name']} · {$cur['year_name']}";
            Audit::log('term_transition', 'terms', (int)$target['id'],
                ['term_id' => (int)$cur['id'], 'label' => "{$cur['name']} · {$cur['year_name']}"],
                ['term_id' => (int)$target['id'], 'label' => $label, 'copied' => $copied]);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->fail('The term could not be started, so nothing was changed. ' . $e->getMessage());
        }

        Session::updateActiveTerm();
        Notification::send(null, 'New term started', "{$label} is now the current term.", 'success', '/admin/years');
        Session::flash('success', "{$label} is now the current term."
            . ($copied > 0 ? ' ' . SchoolCalendar::plural($copied, 'subject teacher') . " copied from {$cur['name']}." : ''));
        $this->redirect();
    }

    /** End of year: carry classes, teachers and students into the next year and start its Term 1. */
    private function startYear(): void {
        $cur = SchoolCalendar::current();
        if (!$cur) $this->fail('There is no current term. Make a term current in Academic Years & Terms first.', 'year');

        $sourceYearId = (int)$cur['academic_year_id'];
        if ((int)($_POST['source_year_id'] ?? 0) !== $sourceYearId) {
            Session::flash('info', "Nothing changed: {$cur['year_name']} is already the current year.");
            $this->redirect('year');
        }

        $plan   = $this->yearPlan($cur);
        $target = $plan['target'];
        $tTerm  = $plan['target_term'];
        if ($plan['blocked'] || !$target || !$tTerm) $this->fail($this->firstBlock($plan) . '. Fix it, then start the new year.', 'year');
        if ((int)($_POST['target_year_id'] ?? 0) !== (int)$target['id'] || (int)($_POST['target_term_id'] ?? 0) !== (int)$tTerm['id']) {
            $this->fail('The calendar changed while this page was open. Check the details below and try again.', 'year');
        }
        $targetYearId = (int)$target['id'];
        $targetTermId = (int)$tTerm['id'];

        DB::beginTransaction();
        try {
            // 1. Classes carry on (matched by name and section), with their form teachers
            $classMap = [];
            foreach (DB::query("SELECT * FROM classes WHERE academic_year_id = ?", [$sourceYearId]) as $c) {
                $sec   = $c['section'] ?? '';
                $newId = DB::queryValue(
                    "SELECT id FROM classes WHERE class_name = ? AND IFNULL(section, '') = ? AND academic_year_id = ?",
                    [$c['class_name'], $sec, $targetYearId]
                );
                if (!$newId) {
                    $newId = DB::insert(
                        "INSERT INTO classes (level_id, class_name, section, academic_year_id, grading_system) VALUES (?, ?, ?, ?, ?)",
                        [$c['level_id'], $c['class_name'], $c['section'], $targetYearId, $c['grading_system'] ?? 'proficiency']
                    );
                }
                $classMap[(int)$c['id']] = (int)$newId;
                DB::execute(
                    "INSERT IGNORE INTO class_teachers (class_id, teacher_id) SELECT ?, teacher_id FROM class_teachers WHERE class_id = ?",
                    [(int)$newId, (int)$c['id']]
                );
            }

            // 2. Promoted and repeating students go to the class chosen in Promotions.
            //    Graduates stay in their final class.
            $rows = DB::query(
                "SELECT sp.student_id, sp.promotion_status, sp.target_class_id, sp.next_class_name, sp.from_class_id
                 FROM student_promotions sp
                 WHERE sp.academic_year_id = ? AND sp.promotion_status IN ('promoted','repeated')
                 ORDER BY sp.set_at, sp.id",
                [$sourceYearId]
            );
            $latest = [];
            foreach ($rows as $p) $latest[$p['student_id']] = $p;   // last decision per student wins

            $promoted = $repeated = $unplaced = 0;
            foreach ($latest as $studentId => $p) {
                if ($p['next_class_name'] === 'Graduated') continue;
                $classId = $this->resolveTargetClass($p, $targetYearId, $classMap);
                if ($classId) {
                    DB::execute(
                        "UPDATE students SET academic_year_id = ?, current_class_id = ? WHERE id = ? AND status = 'active'",
                        [$targetYearId, $classId, $studentId]
                    );
                    $p['promotion_status'] === 'promoted' ? $promoted++ : $repeated++;
                } else {
                    // Never guess a class: move the year only and report it for manual placement
                    DB::execute("UPDATE students SET academic_year_id = ? WHERE id = ? AND status = 'active'", [$targetYearId, $studentId]);
                    $unplaced++;
                }
            }

            // 3. Subject teachers carry into the new Term 1 (from this year's terms only)
            $copied  = 0;
            $srcTerm = $this->assignmentSource($cur);
            if ($srcTerm) {
                $copied = $this->copyAssignments((int)$srcTerm['id'], (int)$targetTermId, $classMap);
            }

            // 4. The new year's Term 1 becomes current
            $this->makeCurrent($targetTermId, $targetYearId);

            $label = "{$target['year_name']} · {$tTerm['name']}";
            Audit::log('year_transition', 'academic_years', $targetYearId,
                ['source_year_id' => $sourceYearId, 'label' => "{$cur['year_name']} · {$cur['name']}"],
                ['target_year_id' => $targetYearId, 'target_term_id' => $targetTermId, 'label' => $label,
                 'promoted' => $promoted, 'repeated' => $repeated, 'unplaced' => $unplaced, 'copied' => $copied]);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->fail('The new year could not be started, so nothing was changed. ' . $e->getMessage(), 'year');
        }

        Session::updateActiveTerm();
        Notification::send(null, 'New academic year started', "{$label} is now the current term.", 'success', '/admin/years');
        $msg = "{$label} is now the current term. " . SchoolCalendar::plural($promoted + $repeated, 'student') . ' moved to their new classes.';
        if ($unplaced > 0) {
            $msg .= ' ' . SchoolCalendar::plural($unplaced, 'student') . ' could not be matched to a class. Place them in a class from Students.';
        }
        Session::flash($unplaced > 0 ? 'warning' : 'success', $msg);
        $this->redirect('year');
    }

    /** One current term and one current year: the given ones. */
    private function makeCurrent(int $termId, int $yearId): void {
        DB::execute("UPDATE terms SET is_active = (id = ?)", [$termId]);
        DB::execute("UPDATE academic_years SET is_active = (id = ?)", [$yearId]);
    }

    /**
     * Find a student's class in the target year without guessing.
     * Order: class chosen at promotion → same class/section for repeaters →
     * exact name + section match. Returns null if there is no single clear match.
     */
    private function resolveTargetClass(array $p, int $targetYearId, array $classMap): ?int {
        if (!empty($p['target_class_id'])) {
            $inTarget = DB::queryValue(
                "SELECT id FROM classes WHERE id = ? AND academic_year_id = ?",
                [(int)$p['target_class_id'], $targetYearId]
            );
            if ($inTarget) return (int)$inTarget;
        }

        if ($p['promotion_status'] === 'repeated' && !empty($p['from_class_id']) && isset($classMap[$p['from_class_id']])) {
            return $classMap[$p['from_class_id']];
        }

        $name = trim((string)$p['next_class_name']);
        if ($name === '') return null;
        $section = (string)DB::queryValue("SELECT IFNULL(section, '') FROM classes WHERE id = ?", [(int)$p['from_class_id']]);

        // "BASIC 9 A" style names include the section; plain "BASIC 9" keeps the old section
        $matches = DB::query(
            "SELECT id FROM classes
             WHERE academic_year_id = ?
               AND (CONCAT(class_name, ' ', IFNULL(section, '')) = ?
                    OR (class_name = ? AND IFNULL(section, '') = ?))",
            [$targetYearId, $name, $name, $section]
        );
        return count($matches) === 1 ? (int)$matches[0]['id'] : null;
    }

    /**
     * Copy subject teachers from one term to another. $classMap (old class id => new
     * class id) is for a new year; without it classes stay the same.
     * A class never gets two subjects of the same name: if the source term had
     * that mistake, the copy keeps the one with a teacher, then the one that
     * belongs to the class's own level.
     */
    private function copyAssignments(int $srcTermId, int $targetTermId, ?array $classMap = null): int {
        $taken = [];   // [class id][lower-case subject name] => true
        foreach (DB::query(
            "SELECT cs.class_id, s.subject_name FROM class_subjects cs
             JOIN subjects s ON s.id = cs.subject_id WHERE cs.term_id = ?",
            [$targetTermId]
        ) as $r) {
            $taken[(int)$r['class_id']][mb_strtolower(trim($r['subject_name']))] = true;
        }

        $copied = 0;
        foreach (DB::query(
            "SELECT cs.class_id, cs.subject_id, cs.teacher_id, s.subject_name
             FROM class_subjects cs
             JOIN subjects s ON s.id = cs.subject_id
             JOIN classes c  ON c.id = cs.class_id
             WHERE cs.term_id = ?
             ORDER BY cs.class_id, (cs.teacher_id IS NOT NULL) DESC, (s.level_id = c.level_id) DESC, cs.id",
            [$srcTermId]
        ) as $a) {
            $cid = $classMap === null ? (int)$a['class_id'] : ($classMap[(int)$a['class_id']] ?? null);
            if (!$cid) continue;
            $name = mb_strtolower(trim($a['subject_name']));
            if (isset($taken[$cid][$name])) continue;
            $taken[$cid][$name] = true;
            $copied += DB::execute(
                "INSERT IGNORE INTO class_subjects (class_id, subject_id, teacher_id, term_id) VALUES (?, ?, ?, ?)",
                [$cid, $a['subject_id'], $a['teacher_id'], $targetTermId]
            );
        }
        return $copied;
    }

    private function firstBlock(array $plan): string {
        if (!empty($plan['last'])) return 'This is the last term of the year';
        foreach ($plan['checks'] as $c) if ($c['state'] === 'block') return $c['title'];
        return 'Something needs fixing first';
    }

    private function e(string $s): string {
        return htmlspecialchars($s, ENT_QUOTES);
    }

    private function fail(string $message, string $task = 'term'): never {
        Session::flash('error', $message);
        $this->redirect($task);
    }

    private function redirect(string $task = ''): never {
        $base = defined('APP_BASE') ? APP_BASE : '';
        header("Location: {$base}/admin/transition" . ($task ? "?task={$task}" : ''));
        exit;
    }
}
