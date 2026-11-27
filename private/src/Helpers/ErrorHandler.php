<?php
/**
 * Error Handler — no more silent blank pages.
 *
 * On the live server PHP errors are hidden, so a crash part-way through a page
 * used to leave a blank screen and no clue. Now every uncaught error:
 *   1. is written to the server's error_log with a short reference code
 *      ("[SBA-ERROR 3F9A1C] /teacher/assessments (teacher#12) …"), and
 *   2. shows the user a clear message with that reference — a JSON message
 *      for autosave requests, a full page if nothing was sent yet, or a
 *      visible notice if the page had already started.
 * In development (APP_DEBUG) the technical message is shown as well.
 */

class ErrorHandler {

    private static bool $handled = false;

    private const FATAL = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];

    public static function register(): void {
        set_exception_handler([self::class, 'onException']);
        register_shutdown_function([self::class, 'onShutdown']);
    }

    public static function onException(Throwable $e): void {
        self::report(get_class($e) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());
    }

    public static function onShutdown(): void {
        $err = error_get_last();
        if ($err && in_array($err['type'], self::FATAL, true)) {
            self::report($err['message'], $err['file'], (int)$err['line'], '');
        }
    }

    private static function report(string $message, string $file, int $line, string $trace): void {
        if (self::$handled) return;
        self::$handled = true;

        $ref = strtoupper(bin2hex(random_bytes(3)));
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $who = 'guest';
        if (session_status() === PHP_SESSION_ACTIVE && class_exists('Session', false)) {
            $who = (Session::role() ?: 'guest') . '#' . (Session::userId() ?: '-');
        }
        error_log("[SBA-ERROR {$ref}] {$uri} ({$who}) {$message} in {$file}:{$line}" . ($trace !== '' ? "\n{$trace}" : ''));

        self::respond($ref, $message, $file, $line);
        self::notify($ref, $uri, $who, $message, $file, $line);
    }

    /** Telegram alert, sent after the user already has their page. Never throws. */
    private static function notify(string $ref, string $uri, string $who, string $message, string $file, int $line): void {
        if (!class_exists('Telegram', false)) return;
        try {
            if (function_exists('litespeed_finish_request')) {
                @litespeed_finish_request();
            } elseif (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            Telegram::alertError($ref, $uri, $who, $message, $file, $line);
        } catch (Throwable $e) {
            error_log('Telegram error alert not sent: ' . $e->getMessage());
        }
    }

    private static function respond(string $ref, string $message, string $file, int $line): void {
        $debug  = defined('APP_DEBUG') && APP_DEBUG;
        $detail = $debug ? $message . ' (' . basename($file) . ':' . $line . ')' : '';
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
               || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

        if (!headers_sent()) {
            // Throw away any half-built page so the message stands on its own
            while (ob_get_level() > 0) ob_end_clean();
            http_response_code(500);

            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => "Something went wrong (reference {$ref}). Please try again, or tell the admin this reference.",
                ]);
                return;
            }
            self::renderPage($ref, $detail);
            return;
        }

        // The page had already started: add a notice the user can see and report
        if ($isAjax) return;
        $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        echo '</textarea></select></script></table>'
           . '<div role="alert" style="position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:99999;'
           . 'width:min(560px,calc(100% - 32px));padding:16px 20px;border-radius:14px;background:#fef2f2;'
           . 'border:1px solid #fca5a5;color:#991b1b;font:500 15px/1.5 system-ui,sans-serif;box-shadow:0 12px 32px rgba(0,0,0,.18);">'
           . '<strong style="display:block;font-size:16px;margin-bottom:4px;">This page did not load completely.</strong>'
           . 'Please reload. If it happens again, tell the admin this reference: <strong>' . $ref . '</strong>'
           . ($detail !== '' ? '<div style="margin-top:8px;font:12px/1.4 monospace;color:#7f1d1d;">' . $h($detail) . '</div>' : '')
           . '</div>';
    }

    private static function renderPage(string $ref, string $detail): void {
        $base = defined('APP_BASE') ? APP_BASE : '';
        $h    = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Something went wrong | Uaddara SBA</title>
  <link rel="stylesheet" href="<?= $base ?>/assets/css/app.css">
</head>
<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;background:var(--clr-bg);margin:0;">
  <main style="text-align:center;padding:2rem 1rem;max-width:480px;">
    <h1 style="font-size:1.5rem;font-weight:700;margin:0 0 .5rem;color:var(--clr-text);">Something went wrong</h1>
    <p style="color:var(--clr-text-muted);margin:0 0 .5rem;">This page could not be loaded. Please try again.</p>
    <p style="color:var(--clr-text-muted);margin:0 0 2rem;">If it keeps happening, tell the admin this reference: <strong style="color:var(--clr-text);"><?= $ref ?></strong></p>
    <?php if ($detail !== ''): ?>
    <pre style="text-align:left;white-space:pre-wrap;font-size:12px;background:#fef2f2;color:#7f1d1d;padding:12px;border-radius:8px;margin:0 0 2rem;"><?= $h($detail) ?></pre>
    <?php endif; ?>
    <a href="javascript:location.reload()" class="btn btn-primary" style="margin-right:.5rem;">Try again</a>
    <a href="<?= $base ?>/" class="btn btn-secondary">Go to dashboard</a>
  </main>
</body>
</html>
        <?php
    }
}
