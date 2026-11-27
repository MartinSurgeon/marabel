<?php
/**
 * Route table and core helper list.
 * Read by index.php, by System Check (to see that every page's files are on
 * the server) and by the Telegram command-line script (private/cli/telegram.php).
 */

// Loaded on every request
$coreHelpers = ['DB', 'Config', 'Session', 'CSRF', 'Validator', 'SMS', 'Notification', 'Guard', 'Audit'];

// Loaded when present: a missing one must never take the whole site down
$optionalHelpers = ['ErrorHandler', 'Telegram', 'Activity', 'SystemStatus'];

// Route definitions: [pattern, template, roles_allowed, controller]
$routes = [
    // ── Public ──────────────────────────────────────────────
    '/'                              => ['auth/login',                    [], 'Auth\\AuthController'],
    '/login'                         => ['auth/login',                    [], 'Auth\\AuthController'],
    '/logout'                        => ['auth/logout',                   [], 'Auth\\AuthController'],
    '/otp'                           => ['auth/otp',                      [], 'Auth\\AuthController'],
    '/forgot-password'               => ['auth/forgot_password',          [], 'Auth\\ForgotPasswordController'],
    '/forgot-password/verify'        => ['auth/forgot_password_verify',   [], 'Auth\\ForgotPasswordController'],
    '/forgot-password/reset'         => ['auth/forgot_password_reset',    [], 'Auth\\ForgotPasswordController'],
    '/debug'                         => ['debug',                         [], null],
    '/telegram/webhook'              => [null,                            [], 'Telegram\\WebhookController'],

    // ── Admin ────────────────────────────────────────────────
    '/admin'                    => ['admin/dashboard',     ['admin'], 'Admin\\DashboardController'],
    '/admin/years'              => ['admin/academic_years',['admin'], 'Admin\\AcademicController'],
    '/admin/terms'              => ['admin/academic_years',['admin'], 'Admin\\AcademicController'],
    '/admin/transition'         => ['admin/transition',    ['admin'], 'Admin\\TransitionController'],
    '/admin/transition/terms'   => [null,                  ['admin'], 'Admin\\TransitionController'],
    '/admin/classes'            => ['admin/classes',       ['admin'], 'Admin\\ClassController'],
    '/admin/subjects'           => ['admin/subjects',      ['admin'], 'Admin\\SubjectController'],
    '/admin/teachers'           => ['admin/teachers',      ['admin'], 'Admin\\TeacherController'],
    '/admin/students'           => ['admin/students',      ['admin'], 'Admin\\StudentController'],
    '/admin/import'             => ['admin/import_students',['admin'], 'Admin\\StudentImportController'],
    '/admin/export'             => ['admin/export',        ['admin'], 'Admin\\ExportController'],
    '/admin/publish'            => ['admin/publish',       ['admin'], 'Admin\\PublishController'],
    '/admin/publish/print'      => ['report_card/bulk_print',['admin'], 'Reports\\BulkPrintController'],
    '/admin/settings'           => ['admin/settings',      ['admin'], 'Admin\\SettingsController'],
    '/admin/system-check'       => ['admin/system_check',  ['admin'], 'Admin\\SystemCheckController'],
    '/admin/telegram'           => ['admin/telegram',      ['admin'], 'Admin\\TelegramController'],

    '/admin/sms'                => ['admin/sms',           ['admin'], 'Admin\\SMSController'],
    '/admin/promotions'         => ['admin/promotions',    ['admin','teacher'], 'Admin\\PromotionController'],
    '/admin/remarks'            => ['admin/remarks',       ['admin'], 'Admin\\RemarkController'],
    '/admin/assessments'        => ['admin/assessments',   ['admin'], 'Admin\\AssessmentController'],
    '/assessments/results'      => ['assessments/results', ['admin','teacher'], 'Reports\\AssessmentResultsController'],
    '/admin/notifications'          => [null,                  ['admin', 'teacher', 'parent', 'student'], 'Admin\\NotificationController'],
    '/admin/notifications/read'     => [null,                  ['admin', 'teacher', 'parent', 'student'], 'Admin\\NotificationController'],
    '/admin/notifications/read-all' => [null,                  ['admin', 'teacher', 'parent', 'student'], 'Admin\\NotificationController'],

    // ── Teacher ──────────────────────────────────────────────
    '/teacher'                  => ['teacher/dashboard',   ['admin','teacher'], 'Teacher\\DashboardController'],
    '/teacher/scores'           => ['teacher/score_entry', ['admin','teacher'], 'Teacher\\ScoreController'],
    '/teacher/export-scores'    => [null,                  ['admin','teacher'], 'Teacher\\ScoreExportController'],
    '/teacher/import'           => ['teacher/import',      ['admin','teacher'], 'Teacher\\ImportController'],
    '/teacher/assessments'      => ['teacher/assessment_entry', ['admin','teacher'], 'Teacher\\AssessmentScoreController'],
    '/teacher/class'            => ['teacher/manage_class', ['admin','teacher'], 'Teacher\\ClassManagementController'],
    '/teacher/reports'          => ['teacher/reports',      ['admin','teacher'], 'Teacher\\ReportSelectionController'],
    '/profile/password'         => ['auth/change_password', ['admin','teacher','parent','student'], 'Auth\\ProfileController'],


    // ── Parent ───────────────────────────────────────────────
    '/parent'                   => ['parent/portal',       ['parent'], 'Parent\\PortalController'],

    // ── Student ──────────────────────────────────────────────
    '/student'                  => ['student/portal',      ['student'], 'Student\\PortalController'],

    // ── Report Card (print view — accessible if published) ──
    '/report'                   => ['report_card/print',   ['admin','teacher','parent','student'], 'Reports\\ReportCardController'],
];
