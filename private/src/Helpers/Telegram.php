<?php
/**
 * Telegram alerts — send the admin errors, deploys, a morning summary and an
 * activity digest, and answer /status, /errors, /progress, /activity, /all.
 *
 * Settings and state are small JSON files in private/data/ (not in Git, never
 * touched by a deploy, blocked from the web by .htaccess). They are files, not
 * database rows, so an alert can still be sent when the database is down.
 *
 * Set up from Admin → Telegram Alerts.
 */

class Telegram {

    private const API = 'https://api.telegram.org';

    /** The same error is sent at most once per 15 minutes; repeats are counted. */
    private const ERROR_REPEAT_SECONDS  = 900;
    private const ERROR_ALERTS_PER_HOUR = 30;
    private const LINK_CODE_SECONDS     = 900;
    private const MESSAGE_LIMIT         = 3900;   // Telegram allows 4096 characters
    private const TIMEZONE              = 'Africa/Accra';

    public const ALERTS = [
        'errors'   => ['Errors as they happen', 'Reference code, page, who and what went wrong. Repeats of the same error are grouped: at most one message every 15 minutes.'],
        'deploys'  => ['Each deploy', 'Which version went live, and anything System Check finds.'],
        'daily'    => ['Morning summary', 'System Check, errors in the last 24 hours, yesterday\'s activity and score-entry progress.'],
        'activity' => ['Every action', 'Saves, log-ins and log-outs, grouped into one message every 10 minutes. Never the values typed.'],
    ];

    public const COMMANDS = [
        '/status'   => 'System Check on the live site',
        '/errors'   => 'Latest errors from the PHP log',
        '/progress' => 'Score entry this term: which subjects are not finished',
        '/activity' => 'What people did in the last hour',
        '/all'      => 'All of the above',
        '/unlink'   => 'Stop alerts in this chat',
        '/help'     => 'This list',
    ];

    private static ?array $settings = null;

    // ── Storage ─────────────────────────────────────────────────────

    public static function dataDir(): string {
        $dir = getenv('SBA_DATA_DIR') ?: PRIVATE_PATH . '/data';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        // The bot token lives here: refuse web access even if the site's own
        // .htaccess rule for private/ is ever lost
        if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess',
                "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n"
              . "<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n");
        }
        return $dir;
    }

    private static function defaults(): array {
        return [
            'token'        => '',
            'bot_username' => '',
            'bot_name'     => '',
            'secret'       => '',
            'webhook_url'  => '',
            'webhook_ok'   => false,
            'webhook_error'=> '',
            'chats'        => [],
            'alerts'       => array_fill_keys(array_keys(self::ALERTS), true),
            'daily_time'   => '07:00',
        ];
    }

    public static function settings(): array {
        if (self::$settings === null) {
            $file = self::dataDir() . '/telegram.json';
            $data = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
            $s = self::defaults();
            if (is_array($data)) {
                foreach ($data as $k => $v) {
                    $s[$k] = ($k === 'alerts' && is_array($v)) ? array_merge($s['alerts'], $v) : $v;
                }
            }
            if (!is_array($s['chats'])) $s['chats'] = [];
            self::$settings = $s;
        }
        return self::$settings;
    }

    public static function saveSettings(array $s): bool {
        $file = self::dataDir() . '/telegram.json';
        $tmp  = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false) {
            return false;
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
        self::$settings = $s;
        return true;
    }

    /** Read and change the state file under a lock. $fn receives the state by reference. */
    public static function updateState(callable $fn): mixed {
        $file = self::dataDir() . '/telegram_state.json';
        $fh = @fopen($file, 'c+');
        if (!$fh) return null;
        try {
            flock($fh, LOCK_EX);
            $state = json_decode((string)stream_get_contents($fh), true);
            if (!is_array($state)) $state = [];
            $result = $fn($state);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            fflush($fh);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
        @chmod($file, 0600);
        return $result;
    }

    public static function state(): array {
        $file = self::dataDir() . '/telegram_state.json';
        $data = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
        return is_array($data) ? $data : [];
    }

    // ── Status ──────────────────────────────────────────────────────

    public static function connected(): bool {
        return self::settings()['token'] !== '';
    }

    /** Connected and at least one chat will receive messages. */
    public static function configured(): bool {
        return self::connected() && count(self::settings()['chats']) > 0;
    }

    public static function wants(string $alert): bool {
        return self::configured() && !empty(self::settings()['alerts'][$alert]);
    }

    public static function isLinked(int|string $chatId): bool {
        return isset(self::settings()['chats'][(string)$chatId]);
    }

    // ── Telegram API ────────────────────────────────────────────────

    /** Call a Bot API method. Never logs the token. */
    public static function api(string $method, array $params = [], int $timeout = 8, ?string $token = null): array {
        $token = $token ?? self::settings()['token'];
        if ($token === '') return ['ok' => false, 'description' => 'Telegram is not connected'];

        $url  = rtrim(getenv('SBA_TELEGRAM_API') ?: self::API, '/') . "/bot{$token}/{$method}";
        $body = json_encode($params, JSON_UNESCAPED_UNICODE);
        $err  = '';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
                CURLOPT_TIMEOUT        => $timeout,
            ]);
            $raw = curl_exec($ch);
            if ($raw === false) $err = curl_error($ch);
            unset($ch);                     // closes the handle (curl_close is a no-op since PHP 8)
        } else {
            $ctx = stream_context_create(['http' => [
                'method' => 'POST', 'header' => "Content-Type: application/json\r\n",
                'content' => $body, 'timeout' => $timeout, 'ignore_errors' => true,
            ]]);
            $raw = @file_get_contents($url, false, $ctx);
            if ($raw === false) $err = 'connection failed';
        }

        if ($raw === false || $raw === '') {
            return ['ok' => false, 'description' => 'Could not reach Telegram' . ($err !== '' ? " ({$err})" : '')];
        }
        $data = json_decode((string)$raw, true);
        return is_array($data) ? $data : ['ok' => false, 'description' => 'Unexpected reply from Telegram'];
    }

    /** Send to one chat, split into several messages if long. */
    public static function sendTo(int|string $chatId, string $html, int $timeout = 8): bool {
        $ok = true;
        foreach (self::chunks($html) as $part) {
            $r = self::api('sendMessage', [
                'chat_id' => $chatId, 'text' => $part,
                'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
            ], $timeout);
            if (empty($r['ok'])) {
                $ok = false;
                error_log('Telegram message not sent: ' . ($r['description'] ?? 'unknown reason'));
                break;
            }
        }
        return $ok;
    }

    /** Send to every linked chat. Returns how many received it. */
    public static function broadcast(string $html, int $timeout = 8): int {
        $sent = 0;
        foreach (array_keys(self::settings()['chats']) as $chatId) {
            if (self::sendTo($chatId, $html, $timeout)) $sent++;
        }
        return $sent;
    }

    /** Split on line breaks so no HTML tag is cut in half (tags never span lines). */
    private static function chunks(string $html): array {
        if (mb_strlen($html) <= self::MESSAGE_LIMIT) return [$html];
        $parts = [];
        $cur = '';
        foreach (explode("\n", $html) as $line) {
            $line = mb_strimwidth($line, 0, self::MESSAGE_LIMIT - 10, '…');
            if ($cur !== '' && mb_strlen($cur) + mb_strlen($line) + 1 > self::MESSAGE_LIMIT) {
                $parts[] = $cur;
                $cur = '';
            }
            $cur .= ($cur === '' ? '' : "\n") . $line;
        }
        if ($cur !== '') $parts[] = $cur;
        return $parts;
    }

    // ── Alerts ──────────────────────────────────────────────────────

    /** Called by ErrorHandler after the user has been shown the error page. */
    public static function alertError(string $ref, string $uri, string $who, string $message, string $file, int $line): void {
        if (!self::wants('errors')) return;

        $sig = md5($message . '|' . $file . '|' . $line);
        $now = time();
        $decision = self::updateState(function (array &$st) use ($sig, $now) {
            $st['errors'] = array_filter($st['errors'] ?? [], fn($e) => $now - ($e['t'] ?? 0) < 86400);
            $hour = intdiv($now, 3600);
            if (($st['err_hour'] ?? 0) !== $hour) {
                $st['err_hour']  = $hour;
                $st['err_count'] = 0;
            }
            $prev = $st['errors'][$sig] ?? null;
            if ($prev && $now - $prev['t'] < self::ERROR_REPEAT_SECONDS) {
                $st['errors'][$sig]['skipped'] = ($prev['skipped'] ?? 0) + 1;
                return null;                                   // same error, sent recently
            }
            if (($st['err_count'] ?? 0) >= self::ERROR_ALERTS_PER_HOUR) return null;
            $st['errors'][$sig] = ['t' => $now, 'skipped' => 0];
            $st['err_count'] = ($st['err_count'] ?? 0) + 1;
            return ['repeats' => $prev['skipped'] ?? 0];
        });
        if (!is_array($decision)) return;

        $name = '';
        if (session_status() === PHP_SESSION_ACTIVE && class_exists('Session', false)) {
            $name = (string)Session::get('user_name', '');
        }
        $root  = str_replace('\\', '/', ROOT_PATH) . '/';
        $where = str_replace($root, '', str_replace('\\', '/', $file)) . ':' . $line;

        $text  = '🔴 <b>Error</b> on ' . self::e(self::siteName()) . "\n";
        $text .= 'Reference: <code>' . self::e($ref) . "</code>\n";
        $text .= 'Page: ' . self::e($uri) . "\n";
        $text .= 'User: ' . self::e($name !== '' ? "{$name} ({$who})" : $who) . "\n";
        $text .= 'Error: ' . self::e(mb_strimwidth($message, 0, 600, '…')) . "\n";
        $text .= 'Where: ' . self::e($where) . "\n";
        if ($decision['repeats'] > 0) {
            $text .= '<i>It also happened ' . $decision['repeats'] . " more time(s) since the last alert.</i>\n";
        }
        $text .= '<i>' . self::time($now) . '</i>';
        self::broadcast($text, 4);
    }

    // ── Linking chats ───────────────────────────────────────────────

    /** A one-time code for /start or /link, valid 15 minutes. */
    public static function newLinkCode(): array {
        $code    = (string)random_int(100000, 999999);
        $expires = time() + self::LINK_CODE_SECONDS;
        self::updateState(function (array &$st) use ($code, $expires) {
            $now = time();
            $st['link_codes'] = array_filter($st['link_codes'] ?? [], fn($exp) => $exp > $now);
            $st['link_codes'][$code] = $expires;
        });
        return ['code' => $code, 'expires' => $expires];
    }

    public static function useLinkCode(string $code): bool {
        return (bool)self::updateState(function (array &$st) use ($code) {
            $exp = $st['link_codes'][$code] ?? 0;
            unset($st['link_codes'][$code]);
            return $exp > time();
        });
    }

    public static function linkChat(array $chat): void {
        $s = self::settings();
        $name = $chat['title'] ?? trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? ''));
        if ($name === '' && !empty($chat['username'])) $name = '@' . $chat['username'];
        $s['chats'][(string)$chat['id']] = [
            'name'      => $name !== '' ? $name : 'Chat ' . $chat['id'],
            'type'      => $chat['type'] ?? 'private',
            'linked_at' => time(),
        ];
        self::saveSettings($s);
    }

    public static function unlinkChat(string $chatId): void {
        $s = self::settings();
        unset($s['chats'][$chatId]);
        self::saveSettings($s);
    }

    // ── Formatting ──────────────────────────────────────────────────

    /** Escape text for Telegram's HTML mode. */
    public static function e(string $s): string {
        return htmlspecialchars($s, ENT_NOQUOTES, 'UTF-8');
    }

    /** A time in Ghana, whatever the server's own clock is set to. */
    public static function time(int $ts, string $format = 'd M Y, H:i'): string {
        return (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(self::TIMEZONE))->format($format);
    }

    public static function now(): DateTimeImmutable {
        return new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));
    }

    public static function siteName(): string {
        return defined('SCHOOL_NAME') ? SCHOOL_NAME : 'School';
    }

    public static function helpText(): string {
        $out = '🤖 <b>' . self::e(self::siteName()) . " — SBA bot</b>\nSend one of these:\n";
        foreach (self::COMMANDS as $cmd => $what) {
            $out .= "{$cmd} — " . self::e($what) . "\n";
        }
        return rtrim($out);
    }
}
