<?php
/**
 * Guard Helper — shared data-integrity checks
 * Uaddara Basic School — SBA Management System
 *
 * One place for the rules every write path must follow:
 *  - never trust a value from the browser that the server can derive
 *  - a student must belong to the class being edited
 *  - nothing on a published report can change until it is unpublished
 */

class Guard {

    /**
     * Parse a score typed by a user.
     * Returns ['ok' => bool, 'value' => ?float, 'message' => string].
     * Empty input means "cleared" (value null); text like "abc" is rejected.
     */
    public static function parseScore(mixed $raw, float $max): array {
        $raw = trim((string)($raw ?? ''));
        if ($raw === '') {
            return ['ok' => true, 'value' => null, 'message' => ''];
        }
        if (!is_numeric($raw)) {
            return ['ok' => false, 'value' => null, 'message' => 'Score must be a number'];
        }
        $value = (float)$raw;
        if ($value < 0 || $value > $max) {
            return ['ok' => false, 'value' => null, 'message' => 'Score must be between 0 and ' . $max];
        }
        return ['ok' => true, 'value' => $value, 'message' => ''];
    }

    /**
     * SQL condition: this SBA row is complete — all four components entered.
     * A score of 0 counts as entered; a blank (NULL) does not. Progress bars
     * must use this, not sub_total > 0, which counts a student as done after
     * just one component (and misses students who genuinely scored 0).
     */
    public static function sbaCompleteSql(string $alias): string {
        return "({$alias}.individual_test IS NOT NULL AND {$alias}.group_work IS NOT NULL"
             . " AND {$alias}.class_test IS NOT NULL AND {$alias}.project IS NOT NULL)";
    }

    /** SQL condition: at least one SBA component entered (complete or not). */
    public static function sbaStartedSql(string $alias): string {
        return "({$alias}.individual_test IS NOT NULL OR {$alias}.group_work IS NOT NULL"
             . " OR {$alias}.class_test IS NOT NULL OR {$alias}.project IS NOT NULL)";
    }

    /** True if the student is an active member of the class. */
    public static function studentInClass(int $studentId, int $classId): bool {
        return (bool)DB::queryValue(
            "SELECT COUNT(*) FROM students WHERE id = ? AND current_class_id = ? AND status = 'active'",
            [$studentId, $classId]
        );
    }

    /** True if report cards for this class + term are published (and so frozen). */
    public static function isPublished(int $classId, int $termId): bool {
        return (bool)DB::queryValue(
            "SELECT COUNT(*) FROM report_card_locks WHERE class_id = ? AND term_id = ? AND is_published = 1",
            [$classId, $termId]
        );
    }

    /**
     * The class a student belonged to in a given term.
     * Uses recorded results first, so it stays correct after promotion or graduation.
     */
    public static function termClassId(int $studentId, int $termId): ?int {
        // Current term: an active pupil is in their class now, even if they were
        // moved mid-term and still have marks or a result in the old class
        $classId = DB::queryValue(
            "SELECT s.current_class_id FROM students s
             JOIN classes c ON c.id = s.current_class_id
             JOIN terms t   ON t.id = ? AND t.is_active = 1 AND t.academic_year_id = c.academic_year_id
             WHERE s.id = ? AND s.status = 'active'",
            [$termId, $studentId]
        );
        if ($classId) return (int)$classId;

        // Otherwise the class holding their result (the fuller one if there are two)
        $classId = DB::queryValue(
            "SELECT class_id FROM student_aggregates WHERE student_id = ? AND term_id = ?
             ORDER BY number_of_subjects DESC, id DESC LIMIT 1",
            [$studentId, $termId]
        );
        if ($classId) return (int)$classId;

        // Fall back to any recorded score for that term (the class with the most)
        $classId = DB::queryValue(
            "SELECT cs.class_id FROM class_subjects cs
             JOIN (
                 SELECT class_subject_id FROM computed_scores      WHERE student_id = ? AND term_id = ?
                 UNION ALL SELECT class_subject_id FROM sba_component_scores WHERE student_id = ? AND term_id = ?
                 UNION ALL SELECT class_subject_id FROM exam_scores          WHERE student_id = ? AND term_id = ?
             ) x ON x.class_subject_id = cs.id
             WHERE cs.term_id = ?
             GROUP BY cs.class_id ORDER BY COUNT(*) DESC LIMIT 1",
            [$studentId, $termId, $studentId, $termId, $studentId, $termId, $termId]
        );
        if ($classId) return (int)$classId;

        $current = DB::queryValue("SELECT current_class_id FROM students WHERE id = ?", [$studentId]);
        return $current ? (int)$current : null;
    }

    /** True if a teacher teaches a subject in, or is form teacher of, the class. */
    public static function teacherCanViewClass(int $teacherId, int $classId, int $termId): bool {
        return (bool)DB::queryValue(
            "SELECT (SELECT COUNT(*) FROM class_subjects WHERE class_id = ? AND term_id = ? AND teacher_id = ?)
                  + (SELECT COUNT(*) FROM class_teachers WHERE class_id = ? AND teacher_id = ?)",
            [$classId, $termId, $teacherId, $classId, $teacherId]
        );
    }
}
