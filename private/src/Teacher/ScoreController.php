<?php

/**
 * Teacher Score Entry Controller
 */

require_once PRIVATE_PATH . '/src/Helpers/DB.php';
require_once PRIVATE_PATH . '/src/Helpers/Session.php';

class ScoreController
{

    public function handle(): void
    {
        Session::requireRole('teacher', 'admin');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->saveScore();
            return;
        }

        $this->displayGrid();
    }

    private function displayGrid(): void
    {
        $csId = (int)($_GET['id'] ?? 0);
        if (!$csId) {
            $this->displaySelection();
            return;
        }

        // Get Class Subject Details
        $cs = DB::queryOne(
            "SELECT cs.*, c.class_name, c.section, s.subject_name 
             FROM class_subjects cs
             JOIN classes c ON cs.class_id = c.id
             JOIN subjects s ON cs.subject_id = s.id
             WHERE cs.id = ?",
            [$csId]
        );

        if (!$cs) {
            header('Location: ' . APP_BASE . '/teacher');
            exit;
        }

        // Check ownership (unless admin)
        if (Session::role() === 'teacher' && $cs['teacher_id'] != Session::userId()) {
            Session::flash('error', 'You are not assigned to this class/subject.');
            header('Location: ' . APP_BASE . '/teacher');
            exit;
        }

        // Get Students in this class
        $students = DB::query(
            "SELECT id, student_id_number, full_name, surname, gender 
             FROM students 
             WHERE current_class_id = ? AND status = 'active'
             ORDER BY gender ASC, surname ASC, full_name ASC",
            [$cs['class_id']]
        );

        // Get Existing SBA Scores
        $sbaScores = DB::query(
            "SELECT * FROM sba_component_scores WHERE class_subject_id = ? AND term_id = ?",
            [$csId, $cs['term_id']]
        );
        $sbaMap = [];
        foreach ($sbaScores as $s) {
            $sbaMap[$s['student_id']] = $s;
        }

        // Get Existing Exam Scores
        $examScores = DB::query(
            "SELECT * FROM exam_scores WHERE class_subject_id = ? AND term_id = ?",
            [$csId, $cs['term_id']]
        );
        $examMap = [];
        foreach ($examScores as $e) {
            $examMap[$e['student_id']] = $e;
        }

        global $classSub, $studentList, $sbaData, $examData;
        $classSub    = $cs;
        $studentList = $students;
        $sbaData     = $sbaMap;
        $examData    = $examMap;
    }

    private function saveScore(): void
    {
        // Start output buffering so any stray PHP warnings/notices
        // don't corrupt the JSON response.
        ob_start();

        if (!CSRF::verify()) {
            ob_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Session expired. Please reload the page.']);
            exit;
        }

        $respond = function (array $payload): never {
            ob_clean();
            header('Content-Type: application/json');
            echo json_encode($payload);
            exit;
        };

        $studentId = (int)($_POST['student_id'] ?? 0);
        $csId      = (int)($_POST['class_subject_id'] ?? 0);
        $field     = $_POST['field'] ?? '';

        if (!$studentId || !$csId || !$field) {
            $respond(['success' => false, 'message' => 'Missing parameters']);
        }

        // Term, class and ownership come from the subject record, never from the browser
        $csRow = DB::queryOne("SELECT class_id, term_id, teacher_id, is_locked FROM class_subjects WHERE id = ?", [$csId]);
        if (!$csRow || (Session::role() === 'teacher' && $csRow['teacher_id'] != Session::userId())) {
            $respond(['success' => false, 'message' => 'You are not assigned to this class/subject']);
        }
        $termId = (int)$csRow['term_id'];

        if ($csRow['is_locked'] || Guard::isPublished((int)$csRow['class_id'], $termId)) {
            $respond(['success' => false, 'message' => 'Records are locked']);
        }
        if (!Guard::studentInClass($studentId, (int)$csRow['class_id'])) {
            $respond(['success' => false, 'message' => 'This student is not in this class']);
        }

        $validFields = ['individual_test', 'group_work', 'class_test', 'project', 'raw_score'];
        if (!in_array($field, $validFields)) {
            $respond(['success' => false, 'message' => 'Invalid field']);
        }

        $parsed = Guard::parseScore($_POST['value'] ?? '', $field === 'raw_score' ? 100 : 15);
        if (!$parsed['ok']) {
            $respond(['success' => false, 'message' => $parsed['message']]);
        }
        $value = $parsed['value'];

        try {
            $table = $field === 'raw_score' ? 'exam_scores' : 'sba_component_scores';
            $old   = DB::queryValue(
                "SELECT $field FROM $table WHERE student_id = ? AND class_subject_id = ? AND term_id = ?",
                [$studentId, $csId, $termId]
            );

            if ($field === 'raw_score') {
                $this->updateExamScore($studentId, $csId, $termId, $value);
            } else {
                $this->updateSbaScore($studentId, $csId, $termId, $field, $value);
            }

            Audit::log('score_update', $table, $studentId,
                ['class_subject_id' => $csId, 'term_id' => $termId, $field => $old === false ? null : $old],
                ['class_subject_id' => $csId, 'term_id' => $termId, $field => $value]);

            $respond(['success' => true]);
        } catch (\Throwable $e) {
            error_log('Score save failed: ' . $e->getMessage());
            $respond(['success' => false, 'message' => 'Could not save this score. Please try again.']);
        }
    }

    private function updateSbaScore($studentId, $csId, $termId, $field, $value): void
    {
        $exists = DB::queryOne(
            "SELECT id FROM sba_component_scores WHERE student_id = ? AND class_subject_id = ? AND term_id = ?",
            [$studentId, $csId, $termId]
        );

        if ($exists) {
            DB::execute(
                "UPDATE sba_component_scores SET $field = ?, updated_at = NOW(), entered_by = ? WHERE id = ?",
                [$value, Session::userId(), $exists['id']]
            );
        } else {
            DB::execute(
                "INSERT INTO sba_component_scores (student_id, class_subject_id, term_id, $field, entered_by) 
                 VALUES (?, ?, ?, ?, ?)",
                [$studentId, $csId, $termId, $value, Session::userId()]
            );
        }

        // Recalculate Totals for this student/subject
        $scores = DB::queryOne(
            "SELECT individual_test, group_work, class_test, project 
             FROM sba_component_scores WHERE student_id = ? AND class_subject_id = ? AND term_id = ?",
            [$studentId, $csId, $termId]
        );

        $subTotal = (float)($scores['individual_test'] ?? 0) +
            (float)($scores['group_work'] ?? 0) +
            (float)($scores['class_test'] ?? 0) +
            (float)($scores['project'] ?? 0);

        // If every component is now null/zero AND the incoming value was null
        // (meaning the teacher cleared the field), delete the row entirely
        // instead of leaving a 0.00 ghost record.
        $allEmpty = ($scores['individual_test'] === null || (float)$scores['individual_test'] === 0.0)
            && ($scores['group_work']       === null || (float)$scores['group_work']       === 0.0)
            && ($scores['class_test']       === null || (float)$scores['class_test']       === 0.0)
            && ($scores['project']          === null || (float)$scores['project']          === 0.0);

        if ($allEmpty && $value === null) {
            DB::execute(
                "DELETE FROM sba_component_scores WHERE student_id = ? AND class_subject_id = ? AND term_id = ?",
                [$studentId, $csId, $termId]
            );
            return;
        }

        // Scale 60 -> 50
        $classScore = round(($subTotal / 60) * 50, 2);

        DB::execute(
            "UPDATE sba_component_scores SET sub_total = ?, class_score = ? WHERE student_id = ? AND class_subject_id = ? AND term_id = ?",
            [$subTotal, $classScore, $studentId, $csId, $termId]
        );
    }

    private function updateExamScore($studentId, $csId, $termId, $value): void
    {
        $exists = DB::queryOne(
            "SELECT id FROM exam_scores WHERE student_id = ? AND class_subject_id = ? AND term_id = ?",
            [$studentId, $csId, $termId]
        );

        $examScaled = ($value === null) ? null : round(($value / 100) * 50, 2);

        if ($exists) {
            DB::execute(
                "UPDATE exam_scores SET raw_score = ?, exam_score = ?, updated_at = NOW(), entered_by = ? WHERE id = ?",
                [$value, $examScaled, Session::userId(), $exists['id']]
            );
        } else {
            DB::execute(
                "INSERT INTO exam_scores (student_id, class_subject_id, term_id, raw_score, exam_score, entered_by) 
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$studentId, $csId, $termId, $value, $examScaled, Session::userId()]
            );
        }
    }

    private function displaySelection(): void
    {
        $teacherId = Session::userId();

        // 1. Get Active Term
        $term = DB::queryOne(
            "SELECT t.*, ay.year_name FROM terms t
             JOIN academic_years ay ON t.academic_year_id = ay.id
             WHERE t.is_active = 1 LIMIT 1"
        );

        if (!$term) {
            $assigned = [];
        } else {
            // 2. Get subjects: Admins see all for the term, Teachers see only their assigned ones
            $isAdmin    = (Session::role() === 'admin');
            $whereSql   = $isAdmin ? "cs.term_id = ?" : "cs.teacher_id = ? AND cs.term_id = ?";
            $queryParams = $isAdmin
                ? [$term['id'], $term['id'], $term['id'], $term['id']]
                : [$term['id'], $term['id'], $term['id'], $teacherId, $term['id']];

            // A student counts as done only when every box is filled:
            // all four SBA components / the exam score (0 is a real score).
            $sbaComplete = Guard::sbaCompleteSql('scs');
            $sbaStarted  = Guard::sbaStartedSql('scp');

            $assigned = DB::query(
                "SELECT 
                    cs.id as class_subject_id,
                    cs.is_locked,
                    c.class_name,
                    c.section,
                    s.subject_name,
                    sl.name as level_name,
                    u.full_name as teacher_name,
                    cs.teacher_id,
                    subl.name as subject_level_name,
                    (SELECT COUNT(*) FROM students st WHERE st.current_class_id = c.id AND st.status = 'active') as student_count,
                    (SELECT COUNT(*) FROM sba_component_scores scs
                     JOIN students st2 ON scs.student_id = st2.id AND st2.current_class_id = c.id AND st2.status = 'active'
                     WHERE scs.class_subject_id = cs.id AND scs.term_id = ? AND {$sbaComplete}) as sba_completed_count,
                    (SELECT COUNT(*) FROM sba_component_scores scp
                     JOIN students st4 ON scp.student_id = st4.id AND st4.current_class_id = c.id AND st4.status = 'active'
                     WHERE scp.class_subject_id = cs.id AND scp.term_id = ? AND {$sbaStarted}
                       AND NOT " . Guard::sbaCompleteSql('scp') . ") as sba_partial_count,
                    (SELECT COUNT(*) FROM exam_scores es
                     JOIN students st3 ON es.student_id = st3.id AND st3.current_class_id = c.id AND st3.status = 'active'
                     WHERE es.class_subject_id = cs.id AND es.term_id = ? AND es.raw_score IS NOT NULL) as exam_completed_count
                 FROM class_subjects cs
                 JOIN classes c ON cs.class_id = c.id
                 JOIN subjects s ON cs.subject_id = s.id
                 JOIN school_levels sl ON c.level_id = sl.id
                 LEFT JOIN school_levels subl ON s.level_id = subl.id
                 LEFT JOIN users u ON cs.teacher_id = u.id
                 WHERE {$whereSql}
                 ORDER BY c.class_name ASC, s.sort_order ASC",
                $queryParams
            );
        }

        global $activeTerm, $assignedBundles;
        $activeTerm = $term;
        $assignedBundles = $assigned;
    }
}
