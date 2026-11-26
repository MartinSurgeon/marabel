<?php
/**
 * Front Controller / Router
 * Uaddara Basic School — SBA Management System
 */

// ── Bootstrap ────────────────────────────────────────────────────────
define('ROOT_PATH',    __DIR__);
define('PRIVATE_PATH', __DIR__ . '/private');
define('ASSETS_URL',   '/assets');

// Base URL path for subdirectory installs (e.g. '/marabel' or '' for root).
// Using SCRIPT_NAME alone can be inconsistent with rewrite rules, so prefer deriving
// it from the request URL and this folder name.
$appDir   = basename(__DIR__); // expected: 'marabel'
$reqPath  = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$needle   = '/' . $appDir;
if (is_string($reqPath) && $reqPath !== '' && ($reqPath === $needle || strncmp($reqPath, $needle . '/', strlen($needle) + 1) === 0)) {
    define('APP_BASE', $needle);
} else {
    define('APP_BASE', rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\'));
}

require_once PRIVATE_PATH . '/config/database.php';
require_once PRIVATE_PATH . '/config/app.php';

// Autoload helpers (the System Check page reads this list too)
$coreHelpers = ['DB', 'Config', 'Session', 'CSRF', 'Validator', 'SMS', 'Notification', 'Guard', 'Audit'];
foreach ($coreHelpers as $helper) {
    require_once PRIVATE_PATH . "/src/Helpers/{$helper}.php";
}

// Uncaught errors: log with a reference code and tell the user, never a blank page.
// Loaded only if present: forgetting to upload this one file must not take the
// whole site down (as a missing Guard.php did on 21 Oct 2026).
if (is_file(PRIVATE_PATH . '/src/Helpers/ErrorHandler.php')) {
    require_once PRIVATE_PATH . '/src/Helpers/ErrorHandler.php';
    ErrorHandler::register();
}

// Autoload engine
require_once PRIVATE_PATH . '/src/Engine/GradingEngine.php';

// Start session
session_start();

// ── Configuration ───────────────────────────────────────────────────────────
$rawUri  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

// Strip the structured base path so routes accurately match / or /login
$basePath = defined('APP_BASE') ? APP_BASE : '';

if ($basePath !== '' && strpos($rawUri, $basePath) === 0) {
    $uri = substr($rawUri, strlen($basePath));
} else {
    $uri = $rawUri;
}

$uri      = '/' . ltrim($uri, '/');
$uri      = rtrim($uri, '/') ?: '/';
$method   = $_SERVER['REQUEST_METHOD'];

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

// ── Match route ────────────────────────────────────────────────────
$matched = false;
foreach ($routes as $path => $config) {
    if ($uri === $path) {
        [$template, $roles, $controllerClass] = $config;
        $matched = true;

        // Auth check
        if (!empty($roles)) {
            Session::requireRole(...$roles);
        }

        // Load controller if specified
        if ($controllerClass) {
            $parts      = explode('\\', $controllerClass);
            $dir        = $parts[0];
            $className  = $parts[1] ?? $parts[0];
            $file       = PRIVATE_PATH . "/src/{$dir}/{$className}.php";
            // A missing controller used to be skipped silently, so the page was
            // drawn without its data and crashed half-way — a blank screen (the
            // Speed Tests & Mocks fault of Nov 2026). Stop and name the file.
            if (!file_exists($file)) {
                throw new RuntimeException("Missing file on the server: private/src/{$dir}/{$className}.php (upload it from the project; see Admin → System Check)");
            }
            require_once $file;
            $ctrl = new $className();
            if (method_exists($ctrl, 'handle')) {
                $ctrl->handle();
            }
        }

        // Render template if specified
        if ($template !== null) {
            $templateFile = __DIR__ . "/templates/{$template}.php";
            if (file_exists($templateFile)) {
                include $templateFile;
            } else {
                http_response_code(404);
                include __DIR__ . '/templates/errors/404.php';
            }
        }
        break;
    }
}

if (!$matched) {
    http_response_code(404);
    include __DIR__ . '/templates/errors/404.php';
}
