<?php
/**
 * Result Calculator Helper
 * Uaddara Basic School — SBA Management System
 */

require_once __DIR__ . '/../Engine/GradingEngine.php';

class ResultCalculator {

    /**
     * Computes and saves computed_scores and student_aggregates for an entire class.
     */
    public static function compute(int $classId, int $termId): void {
        // 0. Fetch class grading system
        $classMeta = DB::queryOne("SELECT grading_system FROM classes WHERE id = ?", [$classId]);
        $gradingSystem = $classMeta['grading_system'] ?? 'proficiency';

        // 1. Fetch students and subjects
        $students = DB::query(
            "SELECT id FROM students WHERE current_class_id = ? AND status = 'active'",
            [$classId]
        );
        if (!empty($students)) {
            // Pupils who left the class this term (moved or made inactive) must not keep a
            // result here: Bulk Print and "number in class" are built from these rows.
            // Their marks stay; only the worked-out results are dropped.
            self::clearLeavers($classId, $termId);
        }
        if (empty($students)) {
            // The class has moved on (promotion/graduation): use who was scored in it that term
            $students = DB::query(
                "SELECT DISTINCT x.student_id AS id FROM (
                     SELECT sc.student_id FROM sba_component_scores sc
                     JOIN class_subjects cs ON cs.id = sc.class_subject_id
                     WHERE cs.class_id = ? AND sc.term_id = ?
                     UNION
                     SELECT es.student_id FROM exam_scores es
                     JOIN class_subjects cs ON cs.id = es.class_subject_id
                     WHERE cs.class_id = ? AND es.term_id = ?
                 ) x",
                [$classId, $termId, $classId, $termId]
            );
        }
        $subjects = DB::query(
            "SELECT cs.id, cs.subject_id, s.subject_name 
             FROM class_subjects cs
             JOIN subjects s ON s.id = cs.subject_id
             WHERE cs.class_id = ? AND cs.term_id = ?",
            [$classId, $termId]
        );

        if (empty($students) || empty($subjects)) return;

        $studentIds = array_column($students,  'id');
        $csIds      = array_column($subjects,  'id');

        $sIn  = implode(',', array_fill(0, count($studentIds), '?'));
        $csIn = implode(',', array_fill(0, count($csIds),      '?'));

        // 2. Batch-fetch all SBA component scores for these students/class_subjects
        $compRows = DB::query(
            "SELECT student_id, class_subject_id,
                    individual_test, group_work, class_test, project
             FROM sba_component_scores
             WHERE student_id IN ({$sIn}) AND class_subject_id IN ({$csIn}) AND term_id = ?",
            [...$studentIds, ...$csIds, $termId]
        );
        // Index: [student_id][class_subject_id]
        $compMap = [];
        foreach ($compRows as $row) {
            $compMap[$row['student_id']][$row['class_subject_id']] = $row;
        }

        // 3. Batch-fetch all exam scores
        $examRows = DB::query(
            "SELECT student_id, class_subject_id, raw_score
             FROM exam_scores
             WHERE student_id IN ({$sIn}) AND class_subject_id IN ({$csIn}) AND term_id = ?",
            [...$studentIds, ...$csIds, $termId]
        );
        $examMap = [];
        foreach ($examRows as $row) {
            $examMap[$row['student_id']][$row['class_subject_id']] = $row;
        }

        // 4. Compute scores for each student × subject
        $computedRows  = []; // [class_subject_id => [student_id => result]]
        $studentGrades = []; // [student_id => [subject_name => grade]]

        foreach ($students as $student) {
            $sid            = $student['id'];
            $totalAggregate = 0.0;
            $subjectCount   = 0;

            foreach ($subjects as $cs) {
                $csId = $cs['id'];
                $comp = $compMap[$sid][$csId] ?? null;
                $exam = $examMap[$sid][$csId] ?? null;

                $hasSba = ($comp && (
                    ($comp['individual_test'] !== null && $comp['individual_test'] !== '') ||
                    ($comp['group_work']      !== null && $comp['group_work']      !== '') ||
                    ($comp['class_test']      !== null && $comp['class_test']      !== '') ||
                    ($comp['project']         !== null && $comp['project']         !== '')
                ));
                $hasExam = ($exam && $exam['raw_score'] !== null && $exam['raw_score'] !== '');

                if (!$hasSba && !$hasExam) {
                    // Score inputs are empty or cleared — remove any stale computed row
                    DB::execute(
                        "DELETE FROM computed_scores WHERE student_id = ? AND class_subject_id = ? AND term_id = ?",
                        [$sid, $csId, $termId]
                    );
                    continue;
                }

                $result = GradingEngine::computeFull(
                    (float)($comp['individual_test'] ?? 0),
                    (float)($comp['group_work']      ?? 0),
                    (float)($comp['class_test']      ?? 0),
                    (float)($comp['project']         ?? 0),
                    (float)($exam['raw_score']       ?? 0),
                    $gradingSystem
                );

                // Upsert into computed_scores
                DB::execute(
                    "INSERT INTO computed_scores
                        (student_id, class_subject_id, term_id, class_score, exam_score, overall_total, proficiency_level)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        class_score=?, exam_score=?, overall_total=?, proficiency_level=?",
                    [
                        $sid, $csId, $termId,
                        $result['class_score'], $result['exam_score'],
                        $result['overall_total'], $result['proficiency_level'],
                        $result['class_score'], $result['exam_score'],
                        $result['overall_total'], $result['proficiency_level'],
                    ]
                );

                $computedRows[$csId][$sid] = $result['overall_total'];
                $studentGrades[$sid][$cs['subject_name']] = $result['proficiency_level'];
                $totalAggregate           += $result['overall_total'];
                $subjectCount++;
            }

            // Upsert aggregate
            if ($subjectCount > 0) {
                $aggGrade = null;
                if ($gradingSystem === 'waec') {
                    // WAEC Aggregate (Best 6): 4 Core + 2 Best Electives
                    $aggGrade = GradingEngine::computeWaecAggregate($studentGrades[$sid] ?? []);
                }

                DB::execute(
                    "INSERT INTO student_aggregates
                        (student_id, class_id, term_id, aggregate_score, number_of_subjects, aggregate_grade)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        aggregate_score=?, number_of_subjects=?, aggregate_grade=?",
                    [
                        $sid, $classId, $termId, $totalAggregate, $subjectCount, $aggGrade,
                        $totalAggregate, $subjectCount, $aggGrade,
                    ]
                );
            } else {
                // If no valid subject scores exist for this student, remove stale aggregate
                DB::execute(
                    "DELETE FROM student_aggregates WHERE student_id = ? AND class_id = ? AND term_id = ?",
                    [$sid, $classId, $termId]
                );
            }
        }

        // 5. Subject Positions
        foreach ($subjects as $cs) {
            $csId        = $cs['id'];
            $subjectData = $computedRows[$csId] ?? [];
            if (empty($subjectData)) continue;

            $arr = array_map(
                fn($sid, $ot) => ['student_id' => $sid, 'overall_total' => $ot],
                array_keys($subjectData), $subjectData
            );

            $ranked = GradingEngine::computeSubjectPositions($arr);
            foreach ($ranked as $rs) {
                DB::execute(
                    "UPDATE computed_scores SET subject_position = ?
                     WHERE student_id = ? AND class_subject_id = ? AND term_id = ?",
                    [$rs['subject_position'], $rs['student_id'], $csId, $termId]
                );
            }
        }

        // 6. Class Positions
        $aggregates = DB::query(
            "SELECT student_id, aggregate_score AS aggregate, aggregate_grade
             FROM student_aggregates WHERE class_id = ? AND term_id = ?",
            [$classId, $termId]
        );

        if (!empty($aggregates)) {
            $ranked = $gradingSystem === 'waec'
                ? GradingEngine::computeWaecPositions($aggregates)
                : GradingEngine::computeClassPositions($aggregates);
            foreach ($ranked as $ra) {
                DB::execute(
                    "UPDATE student_aggregates SET class_position = ?
                     WHERE student_id = ? AND class_id = ? AND term_id = ?",
                    [$ra['position'], $ra['student_id'], $classId, $termId]
                );
            }
        }
    }

    public static function termIsActive(int $termId): bool {
        return (int)DB::queryValue("SELECT is_active FROM terms WHERE id = ?", [$termId]) === 1;
    }

    /**
     * Who belongs on this class's report cards for the term.
     * Current term: the pupils active in the class now. Past terms (or a class whose
     * pupils have all moved on): whoever has a result saved for the class.
     * @return int[]
     */
    public static function rollIds(int $classId, int $termId): array {
        if (self::termIsActive($termId)) {
            $ids = array_map('intval', array_column(DB::query(
                "SELECT id FROM students WHERE current_class_id = ? AND status = 'active'",
                [$classId]
            ), 'id'));
            if ($ids) return $ids;
        }
        return array_map('intval', array_column(DB::query(
            "SELECT student_id FROM student_aggregates WHERE class_id = ? AND term_id = ?",
            [$classId, $termId]
        ), 'student_id'));
    }

    /**
     * Drop the worked-out results (never the marks) of pupils who are no longer
     * active in the class. Current term only: in past terms they were members.
     * @return int number of pupils whose results were dropped
     */
    public static function clearLeavers(int $classId, int $termId): int {
        if (!self::termIsActive($termId)) return 0;
        $members = (int)DB::queryValue(
            "SELECT COUNT(*) FROM students WHERE current_class_id = ? AND status = 'active'",
            [$classId]
        );
        if ($members === 0) return 0;   // the class has moved on: its results are history

        $notMember = "NOT EXISTS (SELECT 1 FROM students st
                                  WHERE st.id = %s AND st.current_class_id = ? AND st.status = 'active')";
        $pupils = (int)DB::queryValue(
            "SELECT COUNT(*) FROM student_aggregates sa
             WHERE sa.class_id = ? AND sa.term_id = ? AND " . sprintf($notMember, 'sa.student_id'),
            [$classId, $termId, $classId]
        );
        DB::execute(
            "DELETE sa FROM student_aggregates sa
             WHERE sa.class_id = ? AND sa.term_id = ? AND " . sprintf($notMember, 'sa.student_id'),
            [$classId, $termId, $classId]
        );
        DB::execute(
            "DELETE c FROM computed_scores c
             JOIN class_subjects cs ON cs.id = c.class_subject_id
             WHERE cs.class_id = ? AND c.term_id = ? AND " . sprintf($notMember, 'c.student_id'),
            [$classId, $termId, $classId]
        );
        return $pupils;
    }

    /**
     * Current-term classes that still hold results for pupils no longer in them.
     * @return array<int, array{class_id:int, term_id:int, label:string, pupils:int}>
     */
    public static function leftoverResults(): array {
        return array_map(fn($r) => [
            'class_id' => (int)$r['class_id'],
            'term_id'  => (int)$r['term_id'],
            'label'    => trim($r['class_name'] . ' ' . ($r['section'] ?? '')),
            'pupils'   => (int)$r['pupils'],
        ], DB::query(
            "SELECT sa.class_id, sa.term_id, c.class_name, c.section, COUNT(*) AS pupils
             FROM student_aggregates sa
             JOIN terms t    ON t.id = sa.term_id AND t.is_active = 1
             JOIN classes c  ON c.id = sa.class_id
             JOIN students s ON s.id = sa.student_id
             WHERE NOT (s.current_class_id = sa.class_id AND s.status = 'active')
               AND EXISTS (SELECT 1 FROM students m WHERE m.current_class_id = sa.class_id AND m.status = 'active')
             GROUP BY sa.class_id, sa.term_id, c.class_name, c.section
             ORDER BY c.class_name, c.section"
        ));
    }
}
