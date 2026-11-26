<?php
/**
 * Terminal Remarks Controller (headteacher's comments)
 *
 * The headteacher picks a class, reads each class teacher's remark and adds
 * their own comment, typed or chosen from the quick-remark picker.
 */

require_once PRIVATE_PATH . '/src/Helpers/RemarkBank.php';

class RemarkController {

    public function handle(): void {
        Session::requireRole('admin');

        $classId = (int)($_GET['class_id'] ?? 0);

        // 1. Active term (or the latest one if none is active)
        $term = DB::queryOne("
            SELECT t.*, ay.year_name
            FROM terms t
            JOIN academic_years ay ON t.academic_year_id = ay.id
            WHERE t.is_active = 1 LIMIT 1
        ");
        if (!$term) {
            $term = DB::queryOne("
                SELECT t.*, ay.year_name
                FROM terms t
                JOIN academic_years ay ON t.academic_year_id = ay.id
                ORDER BY t.id DESC LIMIT 1
            ");
        }

        if (!$term) {
            $this->error('No active academic term found.');
        }

        // Handle AJAX save
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            $this->handleAjax((int)$term['id']);
            exit;
        }

        // 2. Classes for the picker, with how many head's remarks are done.
        //    Only the term's own academic year, so each class appears once.
        $classes = DB::query("
            SELECT c.id, c.class_name, c.section, sl.name AS level_name,
                   (SELECT COUNT(*) FROM students s
                    WHERE s.current_class_id = c.id AND s.status = 'active') AS student_count,
                   (SELECT COUNT(*) FROM students s
                    JOIN student_remarks r ON r.student_id = s.id AND r.term_id = ?
                    WHERE s.current_class_id = c.id AND s.status = 'active'
                      AND TRIM(IFNULL(r.headmaster_remark, '')) <> '') AS done_count
            FROM classes c
            JOIN school_levels sl ON sl.id = c.level_id
            WHERE c.academic_year_id = ?
            ORDER BY sl.sort_order, c.class_name, c.section
        ", [$term['id'], $term['academic_year_id']]);

        $selected = null;
        foreach ($classes as $c) {
            if ((int)$c['id'] === $classId) $selected = $c;
        }

        // 3. Students of the chosen class with both remarks
        $students = [];
        if ($selected) {
            $students = DB::query("
                SELECT s.id, s.full_name, s.student_id_number,
                       r.teacher_remark, r.headmaster_remark
                FROM students s
                LEFT JOIN student_remarks r ON r.student_id = s.id AND r.term_id = ?
                WHERE s.current_class_id = ? AND s.status = 'active'
                ORDER BY s.full_name ASC
            ", [$term['id'], $classId]);
        }

        global $activeTerm, $classList, $studentList, $remarkGroups, $selectedClassId, $selectedClass, $resultsLocked;
        $activeTerm      = $term;
        $classList       = $classes;
        $studentList     = $students;
        $selectedClassId = $selected ? $classId : 0;
        $selectedClass   = $selected;
        $remarkGroups    = RemarkBank::groups('headmaster');
        $resultsLocked   = $selected ? Guard::isPublished($classId, (int)$term['id']) : false;
    }

    private function handleAjax(int $termId): void {
        header('Content-Type: application/json');

        if (!CSRF::verify()) {
            echo json_encode(['success' => false, 'message' => 'Your session expired. Reload the page.']);
            return;
        }

        $sid   = (int)($_POST['student_id'] ?? 0);
        $field = $_POST['field'] ?? '';
        $val   = trim((string)($_POST['value'] ?? ''));

        if (mb_strlen($val) > RemarkBank::MAX_LENGTH) {
            echo json_encode(['success' => false, 'message' => 'Remark is too long. Keep it to ' . RemarkBank::MAX_LENGTH . ' characters or fewer.']);
            return;
        }

        // "Save to quick remarks" from the picker page
        if ($field === 'save_predefined') {
            if ($val === '') {
                echo json_encode(['success' => false, 'message' => 'Type a remark first.']);
                return;
            }
            try {
                $this->savePredefined($val, 'headmaster');
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                error_log('Quick remark save failed: ' . $e->getMessage());
                echo json_encode(['success' => false, 'message' => 'Could not add it to quick remarks. Please try again.']);
            }
            return;
        }

        if (!$sid || $field !== 'headmaster_remark') {
            echo json_encode(['success' => false, 'message' => 'Missing or invalid details.']);
            return;
        }

        $classId = (int)DB::queryValue("SELECT current_class_id FROM students WHERE id = ? AND status = 'active'", [$sid]);
        if (!$classId) {
            echo json_encode(['success' => false, 'message' => 'Student not found']);
            return;
        }
        if (Guard::isPublished($classId, $termId)) {
            echo json_encode(['success' => false, 'message' => 'Results are published. Unpublish the class before changing remarks.']);
            return;
        }

        try {
            $old = DB::queryValue("SELECT $field FROM student_remarks WHERE student_id = ? AND term_id = ?", [$sid, $termId]);
            Audit::log('remark_update', 'student_remarks', $sid, ['term_id' => $termId, $field => $old === false ? null : $old], ['term_id' => $termId, $field => $val]);

            $exists = DB::queryOne("SELECT id FROM student_remarks WHERE student_id = ? AND term_id = ?", [$sid, $termId]);
            if ($exists) {
                DB::execute(
                    "UPDATE student_remarks SET $field = ?, updated_by = ?, updated_at = NOW() WHERE id = ?",
                    [$val, Session::userId(), $exists['id']]
                );
            } else {
                DB::execute(
                    "INSERT INTO student_remarks (student_id, term_id, $field, updated_by) VALUES (?, ?, ?, ?)",
                    [$sid, $termId, $val, Session::userId()]
                );
            }
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            error_log('Remark save failed: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Could not save. Please try again.']);
        }
    }

    private function savePredefined(string $content, string $category): void {
        $content = trim($content);
        if (!$content || RemarkBank::isBuiltIn($content, $category)) return;
        $exists = DB::queryOne("SELECT id FROM predefined_remarks WHERE category = ? AND content = ?", [$category, $content]);
        if (!$exists) {
            DB::execute("INSERT INTO predefined_remarks (category, content, created_by) VALUES (?, ?, ?)", [$category, $content, Session::userId()]);
        }
    }

    private function error(string $msg): never {
        Session::flash('error', $msg);
        header('Location: ' . APP_BASE . '/admin');
        exit;
    }
}
