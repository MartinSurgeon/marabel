<?php
/**
 * Test-only stand-in for the Telegram Bot API, for `php -S`.
 * Records every call in output/telegram_calls.jsonl and answers like Telegram.
 * Nothing is ever sent to the real Telegram during tests.
 */
const VALID_TOKEN = '123456789:TESTTOKEN_abcdefghijklmnopqrstuvwxyz';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
preg_match('#^/bot([^/]+)/(\w+)$#', (string)$path, $m);
$token  = $m[1] ?? '';
$method = $m[2] ?? '';
$body   = json_decode((string)file_get_contents('php://input'), true) ?: [];

file_put_contents(__DIR__ . '/output/telegram_calls.jsonl',
    json_encode(['method' => $method, 'body' => $body], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
    FILE_APPEND | LOCK_EX);

header('Content-Type: application/json');
if ($token !== VALID_TOKEN) {
    http_response_code(401);
    exit(json_encode(['ok' => false, 'error_code' => 401, 'description' => 'Unauthorized']));
}
echo json_encode(match ($method) {
    'getMe'          => ['ok' => true, 'result' => ['id' => 42, 'is_bot' => true, 'first_name' => 'Test Bot', 'username' => 'test_sba_bot']],
    'getWebhookInfo' => ['ok' => true, 'result' => ['url' => 'https://example.test/telegram/webhook', 'pending_update_count' => 0]],
    'sendMessage'    => ['ok' => true, 'result' => ['message_id' => random_int(1, 99999)]],
    default          => ['ok' => true, 'result' => true],
});
