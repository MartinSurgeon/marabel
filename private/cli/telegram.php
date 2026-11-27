<?php
/**
 * Telegram messages that are not triggered by a page:
 *
 *   php private/cli/telegram.php deploy   after each cPanel deploy (.cpanel.yml)
 *   php private/cli/telegram.php cron     every 10 minutes (cPanel → Cron Jobs):
 *                                          activity digest + morning summary
 *   php private/cli/telegram.php daily    send the morning summary now
 *   php private/cli/telegram.php test     send a test message
 *   php private/cli/telegram.php status   print System Check here (nothing sent)
 *
 * Exits quietly when Telegram is not set up, so the deploy never fails on it.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ROOT_PATH',    dirname(__DIR__, 2));
define('PRIVATE_PATH', ROOT_PATH . '/private');
define('ASSETS_URL',   '/assets');
define('APP_BASE',     '');
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'cli';     // production settings, not local development

// The test suite points this at its throwaway database
$testDb = getenv('SBA_TEST_DB');
if ($testDb && str_ends_with($testDb, '_test')) {
    define('DB_NAME', $testDb);
}

require PRIVATE_PATH . '/config/database.php';
require PRIVATE_PATH . '/config/app.php';
require PRIVATE_PATH . '/src/routes.php';
foreach (array_merge($coreHelpers, $optionalHelpers) as $helper) {
    if (is_file(PRIVATE_PATH . "/src/Helpers/{$helper}.php")) {
        require_once PRIVATE_PATH . "/src/Helpers/{$helper}.php";
    }
}

$cmd = $argv[1] ?? 'help';

if ($cmd === 'status') {
    echo strip_tags(SystemStatus::statusText()), "\n";
    exit(0);
}
if (!in_array($cmd, ['deploy', 'cron', 'daily', 'test'], true)) {
    fwrite(STDERR, "Usage: php telegram.php deploy|cron|daily|test|status\n");
    exit(1);
}
if (!Telegram::configured()) {
    echo "Telegram alerts are not set up (Admin → Telegram Alerts). Nothing sent.\n";
    exit(0);
}

try {
    switch ($cmd) {
        case 'deploy':
            if (Telegram::wants('deploys')) {
                echo 'Deploy message sent to ', Telegram::broadcast(SystemStatus::deployText()), " chat(s).\n";
            }
            break;

        case 'test':
            echo 'Test sent to ', Telegram::broadcast('✅ <b>Test message</b> from the server (' . Telegram::e(Telegram::siteName()) . ').'), " chat(s).\n";
            break;

        case 'daily':
            echo 'Morning summary sent to ', Telegram::broadcast(SystemStatus::dailyText()), " chat(s).\n";
            Telegram::updateState(function (array &$st) { $st['last_daily'] = Telegram::now()->format('Y-m-d'); });
            break;

        case 'cron':
            Telegram::updateState(function (array &$st) { $st['last_cron'] = time(); });

            if (Telegram::wants('activity')) {
                $n = Activity::sendDigest();
                if ($n) echo "Activity digest sent to {$n} chat(s).\n";
            }

            // Morning summary: once a day, at or after the chosen time (Ghana time)
            if (Telegram::wants('daily')) {
                $now   = Telegram::now();
                $today = $now->format('Y-m-d');
                $due   = $now->format('H:i') >= (Telegram::settings()['daily_time'] ?: '07:00');
                $sent  = (Telegram::state()['last_daily'] ?? '') === $today;
                if ($due && !$sent) {
                    Telegram::updateState(function (array &$st) use ($today) { $st['last_daily'] = $today; });
                    echo 'Morning summary sent to ', Telegram::broadcast(SystemStatus::dailyText()), " chat(s).\n";
                }
            }
            break;
    }
} catch (Throwable $e) {
    // Never fail a deploy or fill the cron mailbox with a stack trace
    error_log('Telegram ' . $cmd . ' failed: ' . $e->getMessage());
    echo 'Telegram ', $cmd, ' failed: ', $e->getMessage(), "\n";
}
exit(0);
