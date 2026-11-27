<?php
/**
 * Admin → Telegram Alerts: connect a bot, link phones or groups, choose alerts.
 */

class TelegramController {

    public function handle(): void {
        Session::requireRole('admin');

        if (!class_exists('Telegram', false)) {
            require_once PRIVATE_PATH . '/src/Helpers/Telegram.php';
        }
        if (!class_exists('SystemStatus', false)) {
            require_once PRIVATE_PATH . '/src/Helpers/SystemStatus.php';
        }
        if (!class_exists('Activity', false)) {
            require_once PRIVATE_PATH . '/src/Helpers/Activity.php';
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!CSRF::verify()) {
                Session::flash('error', 'Your session expired. Please try again.');
            } else {
                $this->act((string)($_POST['_action'] ?? ''));
            }
            header('Location: ' . APP_BASE . '/admin/telegram');
            exit;
        }

        $this->show();
    }

    private function act(string $action): void {
        switch ($action) {
            case 'connect':
                $this->connect(trim((string)($_POST['token'] ?? '')));
                break;

            case 'reconnect':
                $this->connect(Telegram::settings()['token']);
                break;

            case 'link_code':
                if (!Telegram::connected()) {
                    Session::flash('error', 'Connect the bot first.');
                    break;
                }
                Session::set('tg_link', Telegram::newLinkCode());
                break;

            case 'unlink':
                $id = (string)($_POST['chat_id'] ?? '');
                $name = Telegram::settings()['chats'][$id]['name'] ?? null;
                if ($name !== null) {
                    Telegram::sendTo($id, '👋 An admin removed this chat. It will get no more alerts.', 4);
                    Telegram::unlinkChat($id);
                    Session::flash('success', "{$name} will no longer get alerts.");
                }
                break;

            case 'alerts':
                $s = Telegram::settings();
                foreach (array_keys(Telegram::ALERTS) as $key) {
                    $s['alerts'][$key] = !empty($_POST['alert'][$key]);
                }
                $time = (string)($_POST['daily_time'] ?? '07:00');
                if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                    $s['daily_time'] = $time;
                }
                Telegram::saveSettings($s)
                    ? Session::flash('success', 'Alert choices saved.')
                    : Session::flash('error', 'Could not save: the server would not let the app write to private/data/.');
                break;

            case 'test':
                $n = Telegram::broadcast('✅ <b>Test message</b> from ' . Telegram::e(Telegram::siteName())
                    . ".\nAlerts reach this chat.\n\n" . Telegram::helpText());
                $total = count(Telegram::settings()['chats']);
                $n === $total
                    ? Session::flash('success', "Test message sent to {$n} chat" . ($n === 1 ? '' : 's') . '.')
                    : Session::flash('error', "Sent to {$n} of {$total} chats. A chat that blocked the bot or deleted it cannot receive messages: remove it and link it again.");
                break;

            case 'summary_now':
                $n = Telegram::broadcast(SystemStatus::dailyText());
                $n > 0 ? Session::flash('success', 'Morning summary sent.') : Session::flash('error', 'The summary could not be sent.');
                break;

            case 'disconnect':
                Telegram::api('deleteWebhook', ['drop_pending_updates' => true], 5);
                $s = Telegram::settings();
                foreach (['token', 'bot_username', 'bot_name', 'secret', 'webhook_url', 'webhook_error'] as $k) $s[$k] = '';
                $s['webhook_ok'] = false;
                $s['chats'] = [];
                Telegram::saveSettings($s);
                Session::delete('tg_link');
                Session::flash('success', 'The bot is disconnected. No more messages will be sent.');
                break;
        }
    }

    private function connect(string $token): void {
        if (!preg_match('/^\d{5,}:[A-Za-z0-9_-]{30,}$/', $token)) {
            Session::flash('error', 'That does not look like a bot token. Copy the whole line BotFather sent, e.g. 123456789:AAH…');
            return;
        }
        $me = Telegram::api('getMe', [], 8, $token);
        if (empty($me['ok'])) {
            Session::flash('error', 'Telegram did not accept this token: ' . ($me['description'] ?? 'no answer') . '.');
            return;
        }

        $s = Telegram::settings();
        $s['token']        = $token;
        $s['bot_username'] = (string)($me['result']['username'] ?? '');
        $s['bot_name']     = (string)($me['result']['first_name'] ?? '');
        $s['secret']       = bin2hex(random_bytes(24));
        $s['webhook_url']  = $this->webhookUrl();

        // Commands need Telegram to reach this site; alerts work either way
        $hook = Telegram::api('setWebhook', [
            'url'                  => $s['webhook_url'],
            'secret_token'         => $s['secret'],
            'allowed_updates'      => ['message'],
            'drop_pending_updates' => true,
        ], 8, $token);
        $s['webhook_ok']    = !empty($hook['ok']);
        $s['webhook_error'] = $s['webhook_ok'] ? '' : (string)($hook['description'] ?? 'no answer');

        if (!Telegram::saveSettings($s)) {
            Session::flash('error', 'Connected, but the settings could not be saved: the server would not let the app write to private/data/.');
            return;
        }
        Telegram::api('setMyCommands', ['commands' => array_map(
            fn($cmd, $desc) => ['command' => ltrim($cmd, '/'), 'description' => $desc],
            array_keys(Telegram::COMMANDS), Telegram::COMMANDS
        )], 5, $token);

        $s['webhook_ok']
            ? Session::flash('success', 'Connected to @' . $s['bot_username'] . '. Now link your phone below.')
            : Session::flash('warning', 'Connected to @' . $s['bot_username'] . ', and alerts will be sent. But Telegram cannot reach this site, so commands like /status will not be answered: ' . $s['webhook_error']);
    }

    private function webhookUrl(): string {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
              || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
        return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . APP_BASE . '/telegram/webhook';
    }

    private function show(): void {
        global $tg, $tgLink, $tgWebhookInfo, $tgLastCron, $tgCronLine, $tgWritable;
        $tg = Telegram::settings();
        unset($tg['token'], $tg['secret']);        // never sent to the page
        $tg['connected'] = Telegram::connected();

        // Show the link box only while its code is still unused
        $link = Session::get('tg_link');
        $open = Telegram::state()['link_codes'] ?? [];
        $tgLink = (is_array($link) && ($link['expires'] ?? 0) > time() && isset($open[$link['code'] ?? ''])) ? $link : null;
        if (!$tgLink && $link) {
            Session::delete('tg_link');
        }

        // Telegram's own view of the webhook: shows why commands are not answered
        $tgWebhookInfo = null;
        if ($tg['connected']) {
            $info = Telegram::api('getWebhookInfo', [], 5);
            $tgWebhookInfo = !empty($info['ok']) ? $info['result'] : null;
        }

        $tgLastCron = (int)(Telegram::state()['last_cron'] ?? 0);
        $tgCronLine = '/usr/local/bin/php ' . str_replace('\\', '/', PRIVATE_PATH) . '/cli/telegram.php cron >/dev/null 2>&1';

        $dir = Telegram::dataDir();
        $tgWritable = is_dir($dir) && is_writable($dir);
    }
}
