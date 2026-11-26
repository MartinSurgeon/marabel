<?php
/**
 * Admin Dashboard Controller
 * Uaddara Basic School — SBA Management System
 */

class DashboardController {

    public function handle(): void {
        global $stats, $activeYear, $activeTerm, $gradingProgress, $pendingPublish, $teacherCommitments, $setupChecklist;
        
        // 1. Basic Stats
        $stats = [
            'students'         => DB::queryOne("SELECT COUNT(*) as c FROM students WHERE status = 'active'")['c'] ?? 0,
            'students_male'    => DB::queryOne("SELECT COUNT(*) as c FROM students WHERE status = 'active' AND gender = 'Male'")['c'] ?? 0,
            'students_female'  => DB::queryOne("SELECT COUNT(*) as c FROM students WHERE status = 'active' AND gender = 'Female'")['c'] ?? 0,
            
            'teachers'         => DB::queryOne("SELECT COUNT(*) as c FROM users WHERE role = 'teacher' AND is_active = 1")['c'] ?? 0,
            'teachers_male'    => DB::queryOne("SELECT COUNT(*) as c FROM users WHERE role = 'teacher' AND is_active = 1 AND gender = 'Male'")['c'] ?? 0,
            'teachers_female'  => DB::queryOne("SELECT COUNT(*) as c FROM users WHERE role = 'teacher' AND is_active = 1 AND gender = 'Female'")['c'] ?? 0,
            
            'classes'          => DB::queryOne("SELECT COUNT(*) as c FROM classes WHERE academic_year_id = (SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1)")['c'] ?? 0,
        ];

        // 2. Active Term Analytics
        $activeYear = DB::queryOne("SELECT id, year_name FROM academic_years WHERE is_active = 1 LIMIT 1")
                   ?? DB::queryOne("SELECT id, year_name FROM academic_years ORDER BY year_name DESC LIMIT 1");

        $activeTerm = DB::queryOne("SELECT * FROM terms WHERE is_active = 1 LIMIT 1");
        if (!$activeTerm && $activeYear) {
            $activeTerm = DB::queryOne(
                "SELECT * FROM terms WHERE academic_year_id = ? ORDER BY term_number DESC LIMIT 1",
                [$activeYear['id']]
            );
        }

        // ── Setup Health Checklist ────────────────────────────────────
        $activeTermId   = DB::queryValue("SELECT id FROM terms WHERE is_active = 1 LIMIT 1") ?? 0;
        $hasActiveYear  = !empty($activeYear);
        $hasActiveTerm  = !empty($activeTermId);
        $hasClasses     = $hasActiveYear && ((int)DB::queryValue("SELECT COUNT(*) FROM classes WHERE academic_year_id = ?", [$activeYear['id'] ?? 0]) > 0);
        $hasAssignments = $hasActiveTerm  && ((int)DB::queryValue("SELECT COUNT(*) FROM class_subjects WHERE term_id = ?", [$activeTermId]) > 0);
        $hasStudents    = ((int)($stats['students'] ?? 0)) > 0;
        $hasPublished   = $hasActiveTerm  && ((int)DB::queryValue("SELECT COUNT(*) FROM report_card_locks WHERE is_published = 1") > 0);

        $setupChecklist = [
            [
                'done'   => $hasActiveYear,
                'label'  => 'Create an Academic Year',
                'detail' => $hasActiveYear ? "Active: {$activeYear['year_name']}" : 'No academic year is active.',
                'link'   => '/admin/years',
                'action' => 'Go to Sessions',
            ],
            [
                'done'   => $hasActiveTerm,
                'label'  => 'Activate a Term',
                'detail' => $hasActiveTerm ? 'A term is currently active.' : 'No term is active. Activate one in Sessions.',
                'link'   => '/admin/years',
                'action' => 'Manage Terms',
            ],
            [
                'done'   => $hasClasses,
                'label'  => 'Set Up Classes',
                'detail' => $hasClasses ? "{$stats['classes']} class(es) set up for this year." : 'No classes created yet.',
                'link'   => '/admin/classes',
                'action' => 'Add Classes',
            ],
            [
                'done'   => $hasAssignments,
                'label'  => 'Assign Teachers to Subjects',
                'detail' => $hasAssignments ? 'Teachers are assigned this term.' : 'No teacher-subject assignments for the active term.',
                'link'   => '/admin/teachers',
                'action' => 'Assign Teachers',
            ],
            [
                'done'   => $hasStudents,
                'label'  => 'Enrol Students',
                'detail' => $hasStudents ? "{$stats['students']} active student(s) enrolled." : 'No students enrolled yet.',
                'link'   => '/admin/students',
                'action' => 'Add Students',
            ],
            [
                'done'   => $hasPublished,
                'label'  => 'Publish Report Cards',
                'detail' => $hasPublished ? 'At least one class result has been published.' : 'No results published yet for this session.',
                'link'   => '/admin/publish',
                'action' => 'Go to Publish',
            ],
        ];
        // ─────────────────────────────────────────────────────────────

        // Initialize empty arrays if no valid term is found
        if (!$activeTerm || !$activeYear) {
            $gradingProgress = ['expected_scores' => 0, 'entered_sba' => 0, 'entered_exam' => 0];
            $pendingPublish = [];
            $teacherCommitments = [];
            return;
        }

        // 3. Grading Progress (School-wide for the active term)
        $progressStats = DB::queryOne("
            SELECT 
                (SELECT SUM(student_count * subject_count) FROM (
                    SELECT c.id, 
                           (SELECT COUNT(*) FROM students s WHERE s.current_class_id = c.id AND s.academic_year_id = ? AND s.status = 'active') as student_count,
                           (SELECT COUNT(*) FROM class_subjects cs WHERE cs.class_id = c.id AND cs.term_id = ?) as subject_count
                    FROM classes c 
                    WHERE c.academic_year_id = ?
                ) as expected) as expected_scores,
                -- Complete entries only (all 4 SBA components / the exam score), counted
                -- the same way as expected_scores: active students in their class this year.
                (SELECT COUNT(*) FROM sba_component_scores x
                   JOIN class_subjects cs ON cs.id = x.class_subject_id AND cs.term_id = x.term_id
                   JOIN classes c ON c.id = cs.class_id AND c.academic_year_id = ?
                   JOIN students s ON s.id = x.student_id AND s.current_class_id = cs.class_id
                                  AND s.status = 'active' AND s.academic_year_id = ?
                  WHERE x.term_id = ? AND " . Guard::sbaCompleteSql('x') . ") as entered_sba,
                (SELECT COUNT(*) FROM exam_scores e
                   JOIN class_subjects cs ON cs.id = e.class_subject_id AND cs.term_id = e.term_id
                   JOIN classes c ON c.id = cs.class_id AND c.academic_year_id = ?
                   JOIN students s ON s.id = e.student_id AND s.current_class_id = cs.class_id
                                  AND s.status = 'active' AND s.academic_year_id = ?
                  WHERE e.term_id = ? AND e.raw_score IS NOT NULL) as entered_exam
        ", [$activeYear['id'], $activeTerm['id'], $activeYear['id'],
            $activeYear['id'], $activeYear['id'], $activeTerm['id'],
            $activeYear['id'], $activeYear['id'], $activeTerm['id']]);

        $gradingProgress = [
            'expected_scores' => (int)($progressStats['expected_scores'] ?? 0),
            'entered_sba'     => (int)($progressStats['entered_sba'] ?? 0),
            'entered_exam'    => (int)($progressStats['entered_exam'] ?? 0),
        ];

        // 4. Pending Publish
        $pendingPublish = DB::query("
            SELECT c.id, c.class_name, c.section, sl.name AS level_name,
                   (SELECT COUNT(*) FROM class_subjects cs WHERE cs.class_id = c.id AND cs.term_id = ?) as total_subjects,
                   (SELECT COUNT(*) FROM class_subjects cs WHERE cs.class_id = c.id AND cs.term_id = ? AND cs.is_locked = 1) as locked_subjects
            FROM classes c
            JOIN school_levels sl ON sl.id = c.level_id
            WHERE c.academic_year_id = ? 
              AND c.id NOT IN (SELECT class_id FROM report_card_locks WHERE term_id = ? AND is_published = 1)
            HAVING locked_subjects > 0
            ORDER BY sl.sort_order, c.class_name
        ", [$activeTerm['id'], $activeTerm['id'], $activeYear['id'], $activeTerm['id']]);

        // 5. Teacher SBA Commitment Levels
        $teacherCommitments = DB::query("
            SELECT u.id, u.full_name, u.phone,
                   COUNT(DISTINCT cs.id) as subjects_assigned,
                   SUM((SELECT COUNT(*) FROM students s WHERE s.current_class_id = cs.class_id AND s.status = 'active')) as expected_entries,
                   (SELECT COUNT(*) FROM sba_component_scores scs 
                    JOIN class_subjects inner_cs ON inner_cs.id = scs.class_subject_id
                    WHERE inner_cs.teacher_id = u.id AND scs.term_id = ?) as actual_entries
            FROM users u
            JOIN class_subjects cs ON cs.teacher_id = u.id
            JOIN classes c ON c.id = cs.class_id AND c.academic_year_id = ?
            WHERE u.role = 'teacher' AND u.is_active = 1 AND cs.term_id = ?
            GROUP BY u.id
            ORDER BY actual_entries / NULLIF(SUM((SELECT COUNT(*) FROM students s WHERE s.current_class_id = cs.class_id AND s.status = 'active')), 0) DESC, u.full_name
            LIMIT 5
        ", [$activeTerm['id'], $activeYear['id'], $activeTerm['id']]);
    }
}