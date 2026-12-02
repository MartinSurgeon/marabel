<?php
/**
 * Academic Controller — Academic Years + Terms
 * Handles: list / store / update / delete / make current, for years and terms.
 *
 * Forms opened from Session Transition carry return=term|year, so after saving
 * the admin lands back on the step they were doing.
 */

require_once __DIR__ . '/../Helpers/SchoolCalendar.php';

class AcademicController {

    public function handle(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'POST') {
            if (!CSRF::verify()) {
                Session::flash('error', 'Your session expired. Reload the page and try again.');
                $this->back();
            }
            match ($_POST['_action'] ?? '') {
                'year_store'    => $this->yearStore(),
                'year_delete'   => $this->yearDelete(),
                'year_activate' => $this->yearActivate(),
                'term_store'    => $this->termStore(),
                'term_delete'   => $this->termDelete(),
                'term_activate' => $this->termActivate(),
                default         => $this->back(),
            };
        }

        global $calendar;
        $calendar = $this->calendar();
    }

    /** Everything the page shows: years grouped around the current one, with their terms. */
    private function calendar(): array {
        $current = SchoolCalendar::current();
        $today   = SchoolCalendar::today();

        $years = DB::query("SELECT * FROM academic_years ORDER BY year_name DESC");
        $terms = DB::query(
            "SELECT t.*, ay.year_name FROM terms t
             JOIN academic_years ay ON ay.id = t.academic_year_id
             ORDER BY t.academic_year_id, t.term_number"
        );

        // What each term and year holds (a term or year with records cannot be deleted)
        $count = fn(string $sql) => array_column(DB::query($sql), 'n', 'k');
        $tSubjects = $count("SELECT term_id k, COUNT(*) n FROM class_subjects GROUP BY term_id");
        $tScores   = $count("SELECT term_id k, COUNT(*) n FROM (SELECT term_id FROM sba_component_scores UNION ALL SELECT term_id FROM exam_scores) s GROUP BY term_id");
        $tPromos   = $count("SELECT term_id k, COUNT(*) n FROM student_promotions GROUP BY term_id");
        $yClasses  = $count("SELECT academic_year_id k, COUNT(*) n FROM classes GROUP BY academic_year_id");
        $yStudents = $count("SELECT academic_year_id k, COUNT(*) n FROM students GROUP BY academic_year_id");
        $yPromos   = $count("SELECT academic_year_id k, COUNT(*) n FROM student_promotions GROUP BY academic_year_id");

        $byYear = [];
        foreach ($terms as $t) {
            $id = (int)$t['id'];
            $t['phase']    = SchoolCalendar::phase($t, $current, $today);
            $t['range']    = SchoolCalendar::range($t['start_date'], $t['end_date']);
            $t['holds']    = SchoolCalendar::listing([
                !empty($tSubjects[$id]) ? SchoolCalendar::plural((int)$tSubjects[$id], 'subject assignment') : '',
                !empty($tScores[$id])   ? SchoolCalendar::plural((int)$tScores[$id], 'score') : '',
                !empty($tPromos[$id])   ? SchoolCalendar::plural((int)$tPromos[$id], 'promotion record') : '',
            ]);
            $byYear[(int)$t['academic_year_id']][(int)$t['term_number']] = $t;
        }

        $currentYear = $current['year_name'] ?? null;
        $groups = ['now' => [], 'next' => [], 'past' => []];
        foreach ($years as $i => $y) {
            $id = (int)$y['id'];
            $y['terms'] = $byYear[$id] ?? [];

            // A missing term starts when the term before it said "next term begins"
            $y['suggest'] = [];
            $older = $byYear[(int)($years[$i + 1]['id'] ?? 0)] ?? [];
            for ($n = 1; $n <= 3; $n++) {
                if (isset($y['terms'][$n])) continue;
                $prev = $n > 1 ? ($y['terms'][$n - 1] ?? null) : ($older ? $older[max(array_keys($older))] : null);
                $y['suggest'][$n] = [
                    'start' => $prev['next_term_begins'] ?? '',
                    'days'  => (int)($prev['total_school_days'] ?? 60) ?: 60,
                ];
            }
            $y['holds'] = SchoolCalendar::listing([
                !empty($yClasses[$id])  ? SchoolCalendar::plural((int)$yClasses[$id], 'class', 'classes') : '',
                !empty($yStudents[$id]) ? SchoolCalendar::plural((int)$yStudents[$id], 'student') : '',
                !empty($yPromos[$id])   ? SchoolCalendar::plural((int)$yPromos[$id], 'promotion record') : '',
            ]);
            $y['is_current'] = $current && (int)$current['academic_year_id'] === $id;
            $y['classes']    = (int)($yClasses[$id] ?? 0);

            if ($y['is_current'])                                   $groups['now'][]  = $y;
            elseif ($currentYear === null || $y['year_name'] > $currentYear) $groups['next'][] = $y;
            else                                                    $groups['past'][] = $y;
        }
        if ($currentYear !== null) $groups['next'] = array_reverse($groups['next']);   // nearest upcoming year first

        // Suggested name for a new year: the one after the latest
        $latest  = $years[0]['year_name'] ?? '';
        $suggest = $latest ? SchoolCalendar::nextYearName($latest) : date('Y') . '/' . (date('Y') + 1);

        return [
            'current'  => $current,
            'today'    => $today,
            'groups'   => $groups,
            'count'    => count($years),
            'suggest'  => $suggest,
            'cloneFrom'=> $current ? ['name' => $current['year_name'], 'classes' => (int)($yClasses[(int)$current['academic_year_id']] ?? 0)] : null,
        ];
    }

    // ── Year ───────────────────────────────────────────────────────────
    private function yearStore(): void {
        $name = trim((string)($_POST['year_name'] ?? ''));
        $id   = (int)($_POST['year_id'] ?? 0);

        if (!SchoolCalendar::validYearName($name)) {
            Session::flash('error', 'Write the year as two years in a row, like ' . date('Y') . '/' . (date('Y') + 1) . '.');
            $this->back();
        }

        try {
            if ($id) {
                DB::execute("UPDATE academic_years SET year_name = ? WHERE id = ?", [$name, $id]);
                Session::updateActiveTerm();
                Session::flash('success', "Academic year renamed to {$name}.");
                $this->back();
            }

            DB::beginTransaction();
            $newYearId = DB::insert("INSERT INTO academic_years (year_name) VALUES (?)", [$name]);

            $made = [];
            if (!empty($_POST['add_terms'])) {
                for ($n = 1; $n <= 3; $n++) {
                    DB::execute("INSERT INTO terms (academic_year_id, term_number, name, total_school_days) VALUES (?, ?, ?, 60)", [$newYearId, $n, "Term {$n}"]);
                }
                $made[] = 'Terms 1 to 3';
            }

            if (!empty($_POST['clone_classes'])) {
                $from = (int)($_POST['clone_source_year_id'] ?? 0);
                if (!$from) {
                    $from = (int)(DB::queryValue("SELECT id FROM academic_years WHERE is_active = 1 AND id <> ? LIMIT 1", [$newYearId])
                        ?: DB::queryValue("SELECT id FROM academic_years WHERE id <> ? ORDER BY year_name DESC LIMIT 1", [$newYearId]));
                }
                if ($from) {
                    require_once __DIR__ . '/ClassController.php';
                    $res = ClassController::cloneYearClasses($from, (int)$newYearId, true);
                    if ($res['cloned_classes'] > 0) $made[] = SchoolCalendar::plural($res['cloned_classes'], 'class', 'classes');
                }
            }
            DB::commit();

            Session::flash('success', "{$name} created" . ($made ? ' with ' . SchoolCalendar::listing($made) : '') . '.');
        } catch (\PDOException $e) {
            if (DB::inTransaction()) DB::rollBack();
            Session::flash('error', $e->getCode() === '23000'
                ? "{$name} already exists."
                : 'The year could not be saved. ' . $e->getMessage());
        }
        $this->back();
    }

    private function yearDelete(): void {
        $id  = (int)($_POST['year_id'] ?? 0);
        $row = $id ? DB::queryOne("SELECT year_name, is_active FROM academic_years WHERE id = ?", [$id]) : null;
        if (!$row) $this->back();

        $current = SchoolCalendar::current();
        if ($row['is_active'] || ($current && (int)$current['academic_year_id'] === $id)) {
            Session::flash('error', "{$row['year_name']} is the current year, so it can't be deleted. Make another year current first.");
            $this->back();
        }

        // Records that would be lost or left pointing nowhere
        $parts = [];
        $classes  = (int)DB::queryValue("SELECT COUNT(*) FROM classes WHERE academic_year_id = ?", [$id]);
        $students = (int)DB::queryValue("SELECT COUNT(*) FROM students WHERE academic_year_id = ?", [$id]);
        $promos   = (int)DB::queryValue("SELECT COUNT(*) FROM student_promotions WHERE academic_year_id = ?", [$id]);
        if ($classes)  $parts[] = SchoolCalendar::plural($classes, 'class', 'classes');
        if ($students) $parts[] = SchoolCalendar::plural($students, 'student');
        if ($promos)   $parts[] = SchoolCalendar::plural($promos, 'promotion record');
        if ($parts) {
            Session::flash('error', "{$row['year_name']} can't be deleted: it has " . SchoolCalendar::listing($parts) . '.');
            $this->back();
        }

        try {
            DB::execute("DELETE FROM academic_years WHERE id = ?", [$id]);
            Session::flash('success', "{$row['year_name']} deleted.");
        } catch (\PDOException $e) {
            Session::flash('error', "{$row['year_name']} can't be deleted: other records still use its terms.");
        }
        $this->back();
    }

    private function yearActivate(): void {
        $id  = (int)($_POST['year_id'] ?? 0);
        $row = $id ? DB::queryOne("SELECT year_name FROM academic_years WHERE id = ?", [$id]) : null;
        if (!$row) $this->back();

        $term = DB::queryOne("SELECT id, name FROM terms WHERE academic_year_id = ? ORDER BY term_number, id LIMIT 1", [$id]);
        if (!$term) {
            Session::flash('error', "{$row['year_name']} has no terms yet. Add Term 1 first, then make it current.");
            $this->back();
        }
        $this->activate((int)$term['id'], $id, 'year_activate', "{$row['year_name']} · {$term['name']}");
    }

    // ── Term ───────────────────────────────────────────────────────────
    private function termStore(): void {
        $v = Validator::make($_POST, [
            'academic_year_id'  => 'required|integer',
            'term_number'       => 'required|integer|min_val:1|max_val:3',
            'name'              => 'required|max:50',
            'total_school_days' => 'required|integer|min_val:1|max_val:366',
        ]);
        if (!empty($v->errors())) {
            Session::flash('error', implode(' ', $v->allErrors()));
            $this->back();
        }

        $id   = (int)($_POST['term_id'] ?? 0);
        $data = [
            'year_id'     => (int)$_POST['academic_year_id'],
            'term_num'    => (int)$_POST['term_number'],
            'name'        => trim($_POST['name']),
            'start_date'  => $this->dateOrNull($_POST['start_date'] ?? ''),
            'end_date'    => $this->dateOrNull($_POST['end_date'] ?? ''),
            'next_begins' => $this->dateOrNull($_POST['next_term_begins'] ?? ''),
            'days'        => (int)$_POST['total_school_days'],
        ];

        $year = DB::queryValue("SELECT year_name FROM academic_years WHERE id = ?", [$data['year_id']]);
        if (!$year) {
            Session::flash('error', 'That academic year no longer exists.');
            $this->back();
        }
        if ($problem = $this->termDateProblem($data, $id)) {
            Session::flash('error', $problem);
            $this->back();
        }

        // Each academic year can have only one Term 1, Term 2 and Term 3
        $clash = DB::queryValue(
            "SELECT id FROM terms WHERE academic_year_id = ? AND term_number = ? AND id <> ?",
            [$data['year_id'], $data['term_num'], $id]
        );
        if ($clash) {
            Session::flash('error', "{$year} already has a Term {$data['term_num']}. Edit that one instead.");
            $this->back();
        }

        $params = [$data['year_id'], $data['term_num'], $data['name'], $data['start_date'], $data['end_date'], $data['next_begins'], $data['days']];
        if ($id) {
            DB::execute(
                "UPDATE terms SET academic_year_id=?, term_number=?, name=?, start_date=?, end_date=?, next_term_begins=?, total_school_days=? WHERE id=?",
                [...$params, $id]
            );
            Session::updateActiveTerm();
            Session::flash('success', "{$data['name']} · {$year} saved.");
        } else {
            DB::insert(
                "INSERT INTO terms (academic_year_id, term_number, name, start_date, end_date, next_term_begins, total_school_days) VALUES (?,?,?,?,?,?,?)",
                $params
            );
            Session::flash('success', "{$data['name']} added to {$year}.");
        }
        $this->back();
    }

    /** Why the dates don't make sense, or '' when they do. */
    private function termDateProblem(array $d, int $id): string {
        if ($d['start_date'] && $d['end_date'] && $d['end_date'] <= $d['start_date']) {
            return 'The end date must be after the start date.';
        }
        if ($d['next_begins'] && $d['end_date'] && $d['next_begins'] <= $d['end_date']) {
            return '"Next term begins" must be after this term ends (' . SchoolCalendar::date($d['end_date']) . ').';
        }
        if ($d['start_date'] && $d['end_date']) {
            $other = DB::queryOne(
                "SELECT name, start_date, end_date FROM terms
                 WHERE academic_year_id = ? AND id <> ? AND start_date IS NOT NULL AND end_date IS NOT NULL
                   AND start_date <= ? AND end_date >= ?
                 LIMIT 1",
                [$d['year_id'], $id, $d['end_date'], $d['start_date']]
            );
            if ($other) {
                return "These dates overlap {$other['name']} (" . SchoolCalendar::range($other['start_date'], $other['end_date']) . ').';
            }
        }
        return '';
    }

    private function dateOrNull(string $v): ?string {
        $v = trim($v);
        if ($v === '') return null;
        $d = DateTime::createFromFormat('!Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : null;
    }

    private function termDelete(): void {
        $id  = (int)($_POST['term_id'] ?? 0);
        $row = $id ? DB::queryOne(
            "SELECT t.name, t.is_active, ay.year_name FROM terms t JOIN academic_years ay ON ay.id = t.academic_year_id WHERE t.id = ?",
            [$id]
        ) : null;
        if (!$row) $this->back();
        $label = "{$row['name']} · {$row['year_name']}";

        if ($row['is_active']) {
            Session::flash('error', "{$label} is the current term, so it can't be deleted. Make another term current first.");
            $this->back();
        }

        $parts  = [];
        $subj   = (int)DB::queryValue("SELECT COUNT(*) FROM class_subjects WHERE term_id = ?", [$id]);
        $scores = (int)DB::queryValue("SELECT (SELECT COUNT(*) FROM sba_component_scores WHERE term_id = ?) + (SELECT COUNT(*) FROM exam_scores WHERE term_id = ?)", [$id, $id]);
        $promos = (int)DB::queryValue("SELECT COUNT(*) FROM student_promotions WHERE term_id = ?", [$id]);
        if ($subj)   $parts[] = SchoolCalendar::plural($subj, 'subject assignment');
        if ($scores) $parts[] = SchoolCalendar::plural($scores, 'score');
        if ($promos) $parts[] = SchoolCalendar::plural($promos, 'promotion record');
        if ($parts) {
            Session::flash('error', "{$label} can't be deleted: it has " . SchoolCalendar::listing($parts) . '.');
            $this->back();
        }

        try {
            DB::execute("DELETE FROM terms WHERE id = ?", [$id]);
            Session::flash('success', "{$label} deleted.");
        } catch (\PDOException $e) {
            Session::flash('error', "{$label} can't be deleted: other records still use it.");
        }
        $this->back();
    }

    private function termActivate(): void {
        $id  = (int)($_POST['term_id'] ?? 0);
        $row = $id ? DB::queryOne(
            "SELECT t.name, t.academic_year_id, ay.year_name FROM terms t JOIN academic_years ay ON ay.id = t.academic_year_id WHERE t.id = ?",
            [$id]
        ) : null;
        if (!$row) $this->back();
        $this->activate($id, (int)$row['academic_year_id'], 'term_activate', "{$row['name']} · {$row['year_name']}");
    }

    /** Make one term (and its year) the current one, and record who did it. */
    private function activate(int $termId, int $yearId, string $action, string $label): never {
        $before = SchoolCalendar::current();
        DB::beginTransaction();
        try {
            DB::execute("UPDATE terms SET is_active = (id = ?)", [$termId]);
            DB::execute("UPDATE academic_years SET is_active = (id = ?)", [$yearId]);
            Audit::log($action, 'terms', $termId,
                $before ? ['term_id' => (int)$before['id'], 'label' => "{$before['name']} · {$before['year_name']}"] : null,
                ['term_id' => $termId, 'label' => $label]);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Session::flash('error', 'The current term could not be changed. ' . $e->getMessage());
            $this->back();
        }

        Session::updateActiveTerm();
        Notification::send(null, 'Current term changed', "{$label} is now the current term.", 'success', '/admin/years');
        Session::flash('success', "{$label} is now the current term.");
        $this->back();
    }

    private function back(): never {
        $base   = defined('APP_BASE') ? APP_BASE : '';
        $return = $_POST['return'] ?? '';
        header('Location: ' . $base . (in_array($return, ['term', 'year'], true) ? "/admin/transition?task={$return}" : '/admin/years'));
        exit;
    }
}
