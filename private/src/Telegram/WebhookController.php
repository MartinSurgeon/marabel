<?php
/**
 * Telegram webhook — Telegram posts every message sent to the bot here.
 *
 * Only Telegram knows the secret set when the bot was connected; anything
 * without it is refused. Only linked chats get answers: a new chat links
 * itself with the one-time code from Admin → Telegram Alerts.
 *
 * Always answers 200, even when a command fails, so Telegram does not keep
 * re-sending the same message.
 */

class WebhookController {

    public function handle(): void {
        header('Content-Type: application/json');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !class_exists('Telegram', false)) {
            http_response_code(404);
            exit('{"ok":false}');
        }
        $secret = (string)Telegram::settings()['secret'];
        $given  = (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
        if ($secret === '' || !hash_equals($secret, $given)) {
            http_response_code(403);
            exit('{"ok":false}');
        }

        $update = json_decode((string)file_get_contents('php://input'), true);
        $msg    = is_array($update) ? ($update['message'] ?? null) : null;
        if (!is_array($msg) || !isset($msg['chat']['id'], $msg['text'])) {
            exit('{"ok":true}');
        }

        try {
            $this->answer($msg['chat'], trim((string)$msg['text']));
        } catch (Throwable $e) {
            error_log('Telegram command failed: ' . $e->getMessage());
            Telegram::sendTo($msg['chat']['id'], 'Sorry, that did not work: ' . Telegram::e(mb_strimwidth($e->getMessage(), 0, 200, '…')));
        }
        exit('{"ok":true}');
    }

    private function answer(array $chat, string $text): void {
        $chatId = $chat['id'];

        // "/status@UaddaraBot extra" → command "/status", argument "extra"
        $parts = preg_split('/\s+/', $text, 2);
        $cmd   = strtolower(preg_replace('/@\S+$/', '', $parts[0] ?? ''));
        $arg   = trim($parts[1] ?? '');

        // Linking: /start CODE (from the "Open in Telegram" button) or /link CODE
        if (in_array($cmd, ['/start', '/link'], true) && $arg !== '') {
            if (Telegram::isLinked($chatId)) {
                Telegram::sendTo($chatId, "✅ This chat is already linked.\n\n" . Telegram::helpText());
            } elseif (preg_match('/^\d{6}$/', $arg) && Telegram::useLinkCode($arg)) {
                Telegram::linkChat($chat);
                Telegram::sendTo($chatId, "✅ <b>Linked.</b> This chat will now get the alerts chosen in Admin → Telegram Alerts.\n\n" . Telegram::helpText());
            } else {
                Telegram::sendTo($chatId, '❌ That code is not valid or has expired. In Admin → Telegram Alerts, press “Link a phone or group” for a new one.');
            }
            return;
        }

        if (!Telegram::isLinked($chatId)) {
            Telegram::sendTo($chatId, '🔒 This bot belongs to ' . Telegram::e(Telegram::siteName())
                . ".\nTo get alerts here, an admin opens Admin → Telegram Alerts and presses “Link a phone or group”.");
            return;
        }

        switch ($cmd) {
            case '/status':
                Telegram::sendTo($chatId, SystemStatus::statusText());
                break;
            case '/errors':
                Telegram::sendTo($chatId, SystemStatus::errorsText());
                break;
            case '/progress':
                Telegram::sendTo($chatId, SystemStatus::progressText());
                break;
            case '/activity':
                Telegram::sendTo($chatId, Activity::recentText());
                break;
            case '/all':
                Telegram::sendTo($chatId, SystemStatus::statusText());
                Telegram::sendTo($chatId, SystemStatus::errorsText());
                Telegram::sendTo($chatId, SystemStatus::progressText());
                Telegram::sendTo($chatId, Activity::recentText());
                break;
            case '/unlink':
                Telegram::unlinkChat((string)$chatId);
                Telegram::sendTo($chatId, '👋 This chat is unlinked and will get no more alerts.');
                break;
            default:
                Telegram::sendTo($chatId, Telegram::helpText());
        }
    }
}
