<?php
/**
 * System Check Controller (admin)
 *
 * Run after deploying or uploading changes. Lists anything missing that would
 * break a page, database updates not yet run, and the latest fatal errors.
 * The checks live in Helpers/SystemStatus.php, which the Telegram bot shares.
 */

class SystemCheckController {

    public function handle(): void {
        Session::requireRole('admin');

        if (!class_exists('SystemStatus', false)) {
            require_once PRIVATE_PATH . '/src/Helpers/SystemStatus.php';
        }

        global $checkFiles, $checkDb, $checkServer, $recentErrors, $errorLogPath, $telegramReady;
        $checkFiles   = SystemStatus::files();
        $checkDb      = SystemStatus::database();
        $checkServer  = SystemStatus::server();
        [$errorLogPath, $recentErrors] = SystemStatus::recentErrors();
        $telegramReady = class_exists('Telegram', false) && Telegram::configured();
    }
}
