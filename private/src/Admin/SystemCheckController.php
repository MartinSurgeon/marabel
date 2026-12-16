<?php
/**
 * System Check Controller (admin)
 *
 * Run after deploying or uploading changes. Lists anything missing that would
 * break a page, database updates not yet run, school data that needs attention
 * this term, and the latest fatal errors.
 * The checks live in Helpers/SystemStatus.php, which the Telegram bot shares.
 */

class SystemCheckController {

    public function handle(): void {
        Session::requireRole('admin');

        if (!class_exists('SystemStatus', false)) {
            require_once PRIVATE_PATH . '/src/Helpers/SystemStatus.php';
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!CSRF::verify()) {
                Session::flash('error', 'Invalid request token.');
            } elseif (($_POST['_action'] ?? '') === 'clear_leftovers') {
                $this->clearLeftovers();
            }
            $base = defined('APP_BASE') ? APP_BASE : '';
            header('Location: ' . $base . '/admin/system-check#sc-data');
            exit;
        }

        global $checkFiles, $checkDb, $checkData, $checkServer, $recentErrors, $errorLogPath, $telegramReady;
        $checkFiles   = SystemStatus::files();
        $checkDb      = SystemStatus::database();
        $checkData    = SystemStatus::schoolData();
        $checkServer  = SystemStatus::server();
        [$errorLogPath, $recentErrors] = SystemStatus::recentErrors();
        $telegramReady = class_exists('Telegram', false) && Telegram::configured();
    }

    /** Drop current-term results of pupils no longer in a class. Marks are kept. */
    private function clearLeftovers(): void {
        require_once PRIVATE_PATH . '/src/Helpers/ResultCalculator.php';
        $pupils = 0;
        $classes = [];
        try {
            DB::beginTransaction();
            foreach (ResultCalculator::leftoverResults() as $c) {
                $pupils += ResultCalculator::clearLeavers($c['class_id'], $c['term_id']);
                $classes[] = $c['label'];
            }
            DB::commit();
        } catch (\Throwable $e) {
            if (DB::inTransaction()) DB::rollBack();
            Session::flash('error', 'Nothing was cleared: ' . $e->getMessage());
            return;
        }
        if ($pupils === 0) {
            Session::flash('info', 'There were no leftover results to clear.');
            return;
        }
        Audit::log('clear_leftover_results', 'student_aggregates', null, null,
            ['classes' => $classes, 'pupils' => $pupils]);
        Session::flash('success', "Cleared leftover results for {$pupils} pupil" . ($pupils === 1 ? '' : 's')
            . ' in ' . implode(', ', $classes) . '. No marks were deleted.');
    }
}
