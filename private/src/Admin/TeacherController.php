<?php
/**
 * Teacher Controller
 * Handles CRUD for teachers and their class/subject assignments
 */

class TeacherController {

    public function handle(): void {
        $method = $_SERVER['REQUEST_METHOD'];

        if ($method === 'POST') {
            if (!CSRF::verify()) {
                Session::flash('error', 'Invalid request token.');
                $this->redirect();
            }
            $action = $_POST['_action'] ?? '';
            match ($action) {
                'teacher_store'  => $this->teacherStore(),
                'teacher_delete' => $this->teacherDelete(),
                'teacher_toggle' => $this->teacherToggle(),
                'assign_subject' => $this->assignSubject(),
                'remove_subject' => $this->removeSubject(),
                'bulk_remove_subjects' => $this->bulkRemoveSubjects(),
                'remove_unassigned' => $this->removeUnassigned(),
                default => $this->redirect(),
            };
        }

        // Prepare data for view
        global $teachersList, $classesList, $subjectsList, $assignmentsList, $activeYearName, $activeTermInfo,
               $unassignedList;

        $activeYear = DB::queryOne("SELECT id, year_name FROM academic_years WHERE is_active = 1 LIMIT 1");
        $activeYearId = $activeYear['id'] ?? null;
        $activeYearName = $activeYear['year_name'] ?? 'None';

        $activeTerm = DB::queryOne("SELECT id, term_number FROM terms WHERE is_active = 1 LIMIT 1");
        $activeTermId = $activeTerm['id'] ?? null;
        $activeTermInfo = $activeTerm ? "Term {$activeTerm['term_number']}" : 'No Active Term';

        $teachersList = DB::query(
            "SELECT u.*, 
                    (SELECT COUNT(DISTINCT ct.class_id) FROM class_teachers ct WHERE ct.teacher_id = u.id) as class_count,
                    (SELECT COUNT(*) FROM class_subjects cs WHERE cs.teacher_id = u.id) as subject_count,
                    (SELECT COUNT(*) FROM class_subjects cs 
                     WHERE cs.teacher_id = u.id AND cs.term_id = ?) as current_year_subjects,
                    (SELECT GROUP_CONCAT(DISTINCT CONCAT(c.class_name, IF(c.section != '', CONCAT(' ', c.section), ''), ' (', s.subject_name, ')') SEPARATOR ', ')
                     FROM class_subjects cs 
                     JOIN classes c ON c.id = cs.class_id
                     JOIN subjects s ON s.id = cs.subject_id
                     WHERE cs.teacher_id = u.id AND cs.term_id = ?) as assignment_summary,
                    (SELECT GROUP_CONCAT(DISTINCT CONCAT(c.class_name, IFNULL(c.section, '')) SEPARATOR ', ')
                     FROM class_teachers ct 
                     JOIN classes c ON c.id = ct.class_id
                     WHERE ct.teacher_id = u.id) as lead_classes,
                    (SELECT GROUP_CONCAT(DISTINCT class_id)
                     FROM class_teachers ct WHERE ct.teacher_id = u.id) as assigned_class_ids
             FROM users u 
             WHERE u.role = 'teacher' 
             ORDER BY u.full_name",
            [$activeTermId, $activeTermId]
        );

        $classesList = DB::query(
            "SELECT c.id, c.class_name, c.section, sl.name as level_name
             FROM classes c
             JOIN school_levels sl ON sl.id = c.level_id
             JOIN academic_years ay ON ay.id = c.academic_year_id
             WHERE ay.is_active = 1
             ORDER BY sl.sort_order, c.class_name"
        );

        $subjectsList = DB::query(
            "SELECT s.id, s.subject_name, sl.name as level_name
             FROM subjects s
             JOIN school_levels sl ON sl.id = s.level_id
             WHERE s.is_active = 1
             ORDER BY sl.sort_order, s.subject_name"
        );

        $assignmentsList = DB::query(
            "SELECT DISTINCT cs.id, cs.teacher_id, c.class_name, c.section, s.subject_name, sl.name as level_name, cs.term_id, t.term_number
             FROM class_subjects cs
             JOIN terms t ON t.id = cs.term_id
             JOIN classes c ON c.id = cs.class_id
             JOIN subjects s ON s.id = cs.subject_id
             JOIN school_levels sl ON sl.id = c.level_id
             JOIN academic_years ay ON ay.id = c.academic_year_id
             WHERE ay.is_active = 1 AND t.is_active = 1
             ORDER BY sl.sort_order, c.class_name, s.subject_name"
        );

        $unassignedList = self::unassignedSubjects();
    }

    /**
     * This term's class subjects with no teacher. They still show on Enter Scores and
     * count towards the class, but no teacher's list includes them.
     */
    public static function unassignedSubjects(): array {
        $rows = DB::query(
            "SELECT cs.id, cs.class_id, cs.subject_id, c.class_name, c.section,
                    s.subject_name, subl.name AS subject_level, (s.level_id <> c.level_id) AS other_level,
                    (SELECT COUNT(*) FROM class_subjects d JOIN subjects ds ON ds.id = d.subject_id
                     WHERE d.class_id = cs.class_id AND d.term_id = cs.term_id
                       AND ds.subject_name = s.subject_name AND d.id <> cs.id) AS same_name
             FROM class_subjects cs
             JOIN terms t    ON t.id = cs.term_id AND t.is_active = 1
             JOIN classes c  ON c.id = cs.class_id
             JOIN subjects s ON s.id = cs.subject_id
             JOIN school_levels sl  ON sl.id  = c.level_id
             JOIN school_levels subl ON subl.id = s.level_id
             WHERE cs.teacher_id IS NULL
             ORDER BY sl.sort_order, c.class_name, c.section, s.subject_name"
        );
        foreach ($rows as &$r) {
            $m = self::markCounts((int)$r['id'], (int)$r['class_id']);
            $r['pupils_with_marks'] = $m['members'];
            $r['leavers_with_marks'] = $m['leavers'];
        }
        unset($r);
        return $rows;
    }

    /**
     * Pupils with any mark (SBA, exam, speed test/mock) on a class subject:
     * members = active in the class now; leavers = moved on or made inactive.
     * @return array{members:int, leavers:int}
     */
    private static function markCounts(int $classSubjectId, int $classId): array {
        $row = DB::queryOne(
            "SELECT COALESCE(SUM(st.current_class_id = ? AND st.status = 'active'), 0) AS members,
                    COALESCE(SUM(NOT (st.current_class_id <=> ? AND st.status = 'active')), 0) AS leavers
             FROM (SELECT student_id FROM sba_component_scores WHERE class_subject_id = ?
                   UNION SELECT student_id FROM exam_scores       WHERE class_subject_id = ?
                   UNION SELECT student_id FROM assessment_scores WHERE class_subject_id = ?
                   UNION SELECT student_id FROM computed_scores   WHERE class_subject_id = ?) x
             JOIN students st ON st.id = x.student_id",
            [$classId, $classId, $classSubjectId, $classSubjectId, $classSubjectId, $classSubjectId]
        );
        return ['members' => (int)($row['members'] ?? 0), 'leavers' => (int)($row['leavers'] ?? 0)];
    }

    private static function hasAnyMarks(int $classSubjectId): bool {
        return (bool)DB::queryValue(
            "SELECT EXISTS(SELECT 1 FROM sba_component_scores WHERE class_subject_id = ?)
                 OR EXISTS(SELECT 1 FROM exam_scores       WHERE class_subject_id = ?)
                 OR EXISTS(SELECT 1 FROM computed_scores   WHERE class_subject_id = ?)
                 OR EXISTS(SELECT 1 FROM assessment_scores WHERE class_subject_id = ?)",
            [$classSubjectId, $classSubjectId, $classSubjectId, $classSubjectId]
        );
    }

    /**
     * Take a subject with no teacher off a class this term. Allowed when no pupil now
     * in the class has a mark for it; marks left by pupils who have moved on or left
     * are deleted with it (they are not used anywhere).
     */
    private function removeUnassigned(): void {
        $id  = (int)($_POST['assignment_id'] ?? 0);
        $row = DB::queryOne(
            "SELECT cs.id, cs.class_id, cs.term_id, cs.teacher_id, c.class_name, c.section, s.subject_name
             FROM class_subjects cs
             JOIN terms t    ON t.id = cs.term_id AND t.is_active = 1
             JOIN classes c  ON c.id = cs.class_id
             JOIN subjects s ON s.id = cs.subject_id
             WHERE cs.id = ?",
            [$id]
        );
        if (!$row) {
            Session::flash('error', 'That subject is not part of the current term.');
            $this->redirect();
        }
        $label = trim($row['class_name'] . ' ' . ($row['section'] ?? '')) . ' ' . $row['subject_name'];
        if ($row['teacher_id']) {
            Session::flash('error', "{$label} has a teacher. Remove it from the teacher's list instead.");
            $this->redirect();
        }
        $m = self::markCounts($id, (int)$row['class_id']);
        if ($m['members'] > 0) {
            $n = $m['members'];
            Session::flash('error', "{$label} was not removed: {$n} pupil" . ($n === 1 ? '' : 's')
                . " in the class " . ($n === 1 ? 'has' : 'have') . " marks for it. Assign a teacher instead.");
            $this->redirect();
        }

        try {
            DB::beginTransaction();
            foreach (['computed_scores', 'sba_component_scores', 'exam_scores', 'assessment_scores'] as $table) {
                DB::execute("DELETE FROM {$table} WHERE class_subject_id = ?", [$id]);
            }
            DB::execute("DELETE FROM class_subjects WHERE id = ? AND teacher_id IS NULL", [$id]);
            require_once PRIVATE_PATH . '/src/Helpers/ResultCalculator.php';
            ResultCalculator::compute((int)$row['class_id'], (int)$row['term_id']);
            Audit::log('subject_removed', 'class_subjects', $id,
                ['label' => $label, 'leavers_marks' => $m['leavers']], null);
            DB::commit();
        } catch (\Throwable $e) {
            if (DB::inTransaction()) DB::rollBack();
            Session::flash('error', "{$label} could not be removed: " . $e->getMessage());
            $this->redirect();
        }
        Session::flash('success', "{$label} removed from the class."
            . ($m['leavers'] ? " Marks of {$m['leavers']} pupil" . ($m['leavers'] === 1 ? '' : 's') . " no longer in the class were deleted with it." : ''));
        $this->redirect();
    }

    private function teacherStore(): void {
        $rules = [
            'full_name' => 'required|max:200',
            'email'     => 'required|email|max:150',
        ];

        $v = Validator::make($_POST, $rules);
        if (!empty($v->errors())) {
            Session::flash('error', implode(' ', $v->allErrors()));
            $this->redirect();
        }

        $email = strtolower(trim($_POST['email']));
        $data = [
            'full_name' => trim($_POST['full_name']),
            'email'     => $email,
            'phone'     => trim($_POST['phone'] ?? ''),
            'gender'    => in_array($_POST['gender'] ?? '', ['Male', 'Female', 'Other'], true) ? $_POST['gender'] : null,
            'role'      => 'teacher',
        ];

        $id = $_POST['teacher_id'] ?? null;
        try {
            DB::beginTransaction();

            if ($id) {
                // Check email collision
                $emailExists = DB::queryOne("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1", [$email, (int)$id]);
                if ($emailExists) {
                    DB::rollBack();
                    Session::flash('error', "Another user is already registered with this email address.");
                    $this->redirect();
                }

                DB::execute(
                    "UPDATE users SET full_name=?, email=?, phone=?, gender=? WHERE id=? AND role='teacher'",
                    [$data['full_name'], $data['email'], $data['phone'], $data['gender'], (int)$id]
                );
                $this->syncTeacherClassrooms((int)$id, $_POST['class_ids'] ?? []);
                DB::commit();
                Session::flash('success', "Teacher record updated.");
            } else {
                // Check for existing email
                $exists = DB::queryOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
                if ($exists) {
                    DB::rollBack();
                    Session::flash('error', "A user with this email already exists.");
                    $this->redirect();
                }
                
                $data['password_hash'] = password_hash('password123', PASSWORD_BCRYPT); // Default password
                $newId = DB::insert(
                    "INSERT INTO users (full_name, email, phone, gender, role, password_hash) VALUES (?,?,?,?,?,?)",
                    array_values($data)
                );
                $this->syncTeacherClassrooms((int)$newId, $_POST['class_ids'] ?? []);
                DB::commit();

                // Notifications
                require_once __DIR__ . '/../Helpers/Notification.php';
                // 1. Welcome the new teacher
                Notification::send(
                    (int)$newId,
                    "Welcome to " . SCHOOL_NAME,
                    "Your account has been created. Your default password is: password123",
                    "success"
                );
                // 2. Alert admins (Audit)
                Notification::sendToRole(
                    'admin',
                    "New Teacher Joined",
                    "Staff member '{$data['full_name']}' was registered by " . Session::get('user_name') . ".",
                    "info"
                );

                // 3. Send SMS with credentials if phone number is provided
                $smsNotice  = '';
                $smsWarning = '';
                $phone = trim($data['phone'] ?? '');
                if (!empty($phone)) {
                    $schoolName = Config::get('school_name', defined('SCHOOL_NAME') ? SCHOOL_NAME : 'Uaddara Basic School');
                    $firstName = explode(' ', trim($data['full_name']))[0];
                    // One SMS segment (160 chars): cheaper, and long multi-part
                    // messages are more likely to be held by network filters.
                    $smsMessage = "Hi {$firstName}, your {$schoolName} teacher account is ready. Log in with {$phone} or your email. Password: password123. Please change it after login.";
                    if (mb_strlen($smsMessage) > 160) {
                        // Long name: drop the school name, the sender ID already shows who it is from
                        $smsMessage = "Hi {$firstName}, your teacher account is ready. Log in with {$phone} or your email. Password: password123. Please change it after login.";
                    }

                    try {
                        $smsResult = SMS::send($phone, $smsMessage, 'broadcast');
                        if (!empty($smsResult['success'])) {
                            $smsNotice = " Login SMS handed to the network for {$phone}. Use SMS Centre > Check delivery to confirm it arrived.";
                        } else {
                            $err = $smsResult['message'] ?? 'SMS delivery failed';
                            $smsWarning = "The welcome SMS to {$phone} was not sent ({$err}). Give the teacher their login details another way.";
                        }
                    } catch (\Throwable $ex) {
                        $smsWarning = "The welcome SMS to {$phone} was not sent (" . $ex->getMessage() . "). Give the teacher their login details another way.";
                        error_log("Teacher welcome SMS error: " . $ex->getMessage());
                    }
                } else {
                    $smsNotice = " (No phone number provided for SMS).";
                }

                Session::flash('success', "Teacher created successfully with default password: password123.{$smsNotice}");
                if ($smsWarning) Session::flash('warning', $smsWarning);
            }
        } catch (\Throwable $e) {
            if (DB::inTransaction()) DB::rollBack();
            Session::flash('error', "Failed to save teacher: " . $e->getMessage());
        }
        $this->redirect();
    }

    private function syncTeacherClassrooms(int $teacherId, array $classIds): void {
        DB::execute("DELETE FROM class_teachers WHERE teacher_id = ?", [$teacherId]);
        foreach ($classIds as $classId) {
            $classId = (int)$classId;
            if ($classId && $teacherId) {
                DB::execute("INSERT IGNORE INTO class_teachers (class_id, teacher_id) VALUES (?, ?)", [$classId, $teacherId]);
            }
        }
    }

    private function teacherDelete(): void {
        $id = (int)($_POST['teacher_id'] ?? 0);
        
        // Prevent deleting if assigned to classes
        $hasClasses  = DB::queryOne("SELECT class_id FROM class_teachers WHERE teacher_id = ? LIMIT 1", [$id]);
        $hasSubjects = DB::queryOne("SELECT id FROM class_subjects WHERE teacher_id = ? LIMIT 1", [$id]);
        
        if ($hasClasses || $hasSubjects) {
            Session::flash('error', "Cannot delete teacher. Please unassign them from all classrooms and subjects first.");
        } else {
            DB::execute("DELETE FROM users WHERE id = ? AND role = 'teacher'", [$id]);
            Session::flash('success', "Teacher removed.");
        }
        $this->redirect();
    }

    private function teacherToggle(): void {
        $id = (int)($_POST['teacher_id'] ?? 0);
        DB::execute("UPDATE users SET is_active = NOT is_active WHERE id = ? AND role = 'teacher'", [$id]);
        Session::flash('success', "Teacher status updated.");
        $this->redirect();
    }

    private function assignSubject(): void {
        $teacherId = (int)($_POST['teacher_id'] ?? 0);
        
        $classIds   = $_POST['class_ids'] ?? [];
        $subjectIds = $_POST['subject_ids'] ?? [];

        if (!is_array($classIds))   $classIds   = [(int)$classIds];
        if (!is_array($subjectIds)) $subjectIds = [(int)$subjectIds];

        $classIds   = array_filter(array_map('intval', $classIds));
        $subjectIds = array_filter(array_map('intval', $subjectIds));

        // Note: term_id is strictly required per term
        $activeYear = DB::queryOne("SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1");
        $activeTerm = null;
        if ($activeYear) {
            $activeTerm = DB::queryOne("SELECT id FROM terms WHERE is_active = 1 AND academic_year_id = ? LIMIT 1", [$activeYear['id']]);
        }
        
        if (!$activeTerm) {
            Session::flash('error', "No active term found. Please activate an academic year and term first.");
            $this->redirect();
        }

        $termId = $activeTerm['id'];

        if ($teacherId && !empty($classIds) && !empty($subjectIds)) {
            $successCount = 0;
            $skipped      = [];   // class already has a different subject with the same name
            $reassigned   = [];   // previous teacher => [class subject, ...]

            try {
                DB::beginTransaction();

                foreach ($classIds as $cid) {
                    foreach ($subjectIds as $sid) {
                        $pair = DB::queryOne(
                            "SELECT c.class_name, c.section, s.subject_name
                             FROM classes c, subjects s WHERE c.id = ? AND s.id = ?",
                            [$cid, $sid]
                        );
                        if (!$pair) continue;
                        $label = trim($pair['class_name'] . ' ' . ($pair['section'] ?? '')) . ' ' . $pair['subject_name'];

                        // Subjects may be shared across levels, but a class must never end up
                        // with two subjects of the same name (reports and aggregates key on the name)
                        $sameName = DB::queryOne(
                            "SELECT sl.name AS level_name, u.full_name AS teacher_name
                             FROM class_subjects cs JOIN subjects s ON s.id = cs.subject_id
                             JOIN school_levels sl ON sl.id = s.level_id
                             LEFT JOIN users u ON u.id = cs.teacher_id
                             WHERE cs.class_id = ? AND cs.term_id = ? AND s.subject_name = ? AND s.id <> ?
                             LIMIT 1",
                            [$cid, $termId, $pair['subject_name'], $sid]
                        );
                        if ($sameName) {
                            $skipped[] = "{$label} (it already has the {$sameName['level_name']} version, "
                                . ($sameName['teacher_name'] ? "taught by {$sameName['teacher_name']}" : 'with no teacher') . ')';
                            continue;
                        }

                        // Check if this class/subject/term combination already exists
                        $existing = DB::queryOne(
                            "SELECT cs.id, cs.teacher_id, u.full_name AS teacher_name
                             FROM class_subjects cs LEFT JOIN users u ON u.id = cs.teacher_id
                             WHERE cs.class_id = ? AND cs.subject_id = ? AND cs.term_id = ? LIMIT 1",
                            [$cid, $sid, $termId]
                        );

                        if ($existing) {
                            if ($existing['teacher_id'] && (int)$existing['teacher_id'] !== $teacherId) {
                                $reassigned[(int)$existing['teacher_id']]['name']     = $existing['teacher_name'];
                                $reassigned[(int)$existing['teacher_id']]['labels'][] = $label;
                            }
                            // Only update the teacher assignment — never insert a duplicate row
                            DB::execute(
                                "UPDATE class_subjects SET teacher_id = ? WHERE id = ?",
                                [$teacherId, $existing['id']]
                            );
                        } else {
                            DB::insert(
                                "INSERT IGNORE INTO class_subjects (class_id, subject_id, teacher_id, term_id) VALUES (?, ?, ?, ?)",
                                [$cid, $sid, $teacherId, $termId]
                            );
                        }
                        $successCount++;
                    }
                }

                DB::commit();
                
                if ($successCount > 0) {
                    // Notify Teacher
                    require_once __DIR__ . '/../Helpers/Notification.php';
                    $classNames = [];
                    $q = "SELECT class_name FROM classes WHERE id IN (" . implode(',', array_fill(0, count($classIds), '?')) . ")";
                    $cData = DB::query($q, $classIds);
                    $classNames = array_column($cData, 'class_name');
                    
                    $msg = "You have been assigned new subject(s) in: " . implode(', ', $classNames) . ".";
                    Notification::send($teacherId, "New Subject Assignment", $msg, "success", "/teacher/scores");

                    $flash = "Assigned {$successCount} subject/class combinations successfully.";
                    foreach ($reassigned as $prevId => $r) {
                        $list = implode(', ', $r['labels']);
                        $flash .= " Moved from {$r['name']}: {$list}.";
                        Notification::send($prevId, "Subject Reassigned", "These subjects have been reassigned to another teacher: {$list}.", "warning", "/teacher/scores");
                    }
                    Session::flash('success', $flash);
                }
                if (!empty($skipped)) {
                    Session::flash('warning', "Not assigned, because a class can have only one subject of each name: "
                        . implode('; ', $skipped) . ". Assign that version instead, or remove it first.");
                }
            } catch (\Throwable $e) {
                if (DB::inTransaction()) DB::rollBack();
                Session::flash('error', "Failed to assign subjects: " . $e->getMessage());
            }
        } else {
            Session::flash('error', "Please select at least one class and one subject.");
        }
        $this->redirect();
    }

    private function removeSubject(): void {
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        if ($assignmentId) {
            // Marks of any kind (SBA, exam, speed test/mock) keep the subject on the class
            if (self::hasAnyMarks($assignmentId)) {
                DB::execute("UPDATE class_subjects SET teacher_id = NULL WHERE id = ?", [$assignmentId]);
                Session::flash('info', "Teacher removed. The subject stays on the class because pupils have marks for it; "
                    . "it is now listed under \"Subjects with no teacher\" at the top of this page.");
            } else {
                // If no scores exist, we can safely delete the assignment record entirely.
                DB::execute("DELETE FROM class_subjects WHERE id = ?", [$assignmentId]);
                Session::flash('success', "Subject assignment removed.");
            }
        }
        $this->redirect();
    }

    private function bulkRemoveSubjects(): void {
        $assignmentIds = $_POST['assignment_ids'] ?? [];
        if (!is_array($assignmentIds)) $assignmentIds = [$assignmentIds];
        $assignmentIds = array_filter(array_map('intval', $assignmentIds));

        if (!empty($assignmentIds)) {
            try {
                DB::beginTransaction();
                $removed = 0;
                $unassigned = 0;
                foreach ($assignmentIds as $id) {
                    // Same rule as removeSubject: marks keep the subject on the class
                    if (self::hasAnyMarks($id)) {
                        DB::execute("UPDATE class_subjects SET teacher_id = NULL WHERE id = ?", [$id]);
                        $unassigned++;
                    } else {
                        DB::execute("DELETE FROM class_subjects WHERE id = ?", [$id]);
                        $removed++;
                    }
                }
                DB::commit();
                Session::flash('success', "Processed " . ($removed + $unassigned) . " subjects: $removed removed"
                    . ($unassigned ? ", $unassigned kept on the class because pupils have marks (now listed under \"Subjects with no teacher\")" : '') . ".");
            } catch (\Throwable $e) {
                if (DB::inTransaction()) DB::rollBack();
                Session::flash('error', "Failed to remove assignments: " . $e->getMessage());
            }
        }
        $this->redirect();
    }

    private function redirect(): never {
        $base = defined('APP_BASE') ? APP_BASE : '';
        header('Location: ' . $base . '/admin/teachers');
        exit;
    }
}
