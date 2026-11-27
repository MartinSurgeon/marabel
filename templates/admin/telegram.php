<?php
/**
 * Admin → Telegram Alerts
 * Four steps, one main button each: connect a bot → link phones/groups →
 * choose alerts → (for timed messages) add the cron job.
 */

$pageTitle = 'Telegram Alerts';
include __DIR__ . '/../layout/header.php';

global $tg, $tgLink, $tgWebhookInfo, $tgLastCron, $tgCronLine, $tgWritable;
$base = defined('APP_BASE') ? APP_BASE : '';
$h    = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$connected = !empty($tg['connected']);
$bot       = (string)($tg['bot_username'] ?? '');
$chats     = $tg['chats'] ?? [];
$alerts    = $tg['alerts'] ?? [];

$hookError = '';
if ($connected) {
    if (empty($tg['webhook_ok'])) {
        $hookError = (string)($tg['webhook_error'] ?? '');
    } elseif (!empty($tgWebhookInfo['last_error_message'])) {
        $hookError = $tgWebhookInfo['last_error_message']
                   . (!empty($tgWebhookInfo['last_error_date']) ? ' (' . Telegram::time((int)$tgWebhookInfo['last_error_date']) . ')' : '');
    }
}

$needsCron = !empty($alerts['daily']) || !empty($alerts['activity']);
$cronAge   = $tgLastCron ? time() - $tgLastCron : null;
$cronOk    = $cronAge !== null && $cronAge < 1800;
$ago = function (int $s): string {
    if ($s < 90) return 'just now';
    if ($s < 5400) return round($s / 60) . ' minutes ago';
    if ($s < 172800) return round($s / 3600) . ' hours ago';
    return round($s / 86400) . ' days ago';
};
?>

<div class="tg-head">
  <h1 class="tg-title">Telegram Alerts</h1>
  <p class="tg-sub">Get errors, deploys, a morning summary and every action in the app on your phone, and ask the bot for <code>/status</code> at any time.</p>
</div>

<?php if (!$tgWritable): ?>
<div class="alert alert-danger mb-4" role="alert">
  The app cannot save its Telegram settings: the folder <code>private/data/</code> is missing or not writable. In cPanel → File Manager, create it inside <code>private</code> with permissions 700.
</div>
<?php endif; ?>

<!-- ── 1. Connect ───────────────────────────────────────────── -->
<section class="card tg-card" aria-labelledby="tg-1">
  <h2 class="tg-h2" id="tg-1"><span class="tg-step <?= $connected ? 'is-done' : '' ?>"><?= $connected ? '✓' : '1' ?></span> Connect a bot</h2>

  <?php if (!$connected): ?>
  <ol class="tg-howto">
    <li>In Telegram, open <a href="https://t.me/BotFather" target="_blank" rel="noopener"><strong>@BotFather</strong></a> and send <code>/newbot</code>.</li>
    <li>Give it a name (e.g. <em>Uaddara SBA</em>) and a username ending in <em>bot</em> (e.g. <em>uaddara_sba_bot</em>).</li>
    <li>BotFather replies with a <strong>token</strong> like <code>123456789:AAH…</code>. Copy it and paste it here.</li>
  </ol>
  <form method="POST" class="tg-form">
    <?= CSRF::field() ?>
    <input type="hidden" name="_action" value="connect">
    <label class="form-label" for="tg-token">Bot token</label>
    <div class="tg-row">
      <input id="tg-token" name="token" type="password" class="form-control" autocomplete="off" spellcheck="false"
             placeholder="123456789:AAH…" required>
      <button class="btn btn-primary" type="submit">Connect</button>
    </div>
    <p class="tg-note">The token stays on the server. It is never shown again or sent to anyone else.</p>
  </form>
  <?php else: ?>
  <p class="tg-line">Connected to <a href="https://t.me/<?= $h($bot) ?>" target="_blank" rel="noopener"><strong>@<?= $h($bot) ?></strong></a><?= !empty($tg['bot_name']) ? ' (' . $h($tg['bot_name']) . ')' : '' ?>.</p>
  <?php if ($hookError === ''): ?>
    <p class="tg-line tg-good">Commands such as /status are answered.</p>
  <?php else: ?>
    <div class="tg-warn" role="status">
      <strong>Alerts work, but commands are not answered.</strong> Telegram could not reach this site:
      <code><?= $h($hookError) ?></code>.
      <?php if (str_starts_with((string)($tg['webhook_url'] ?? ''), 'http:')): ?>The site must be opened with <strong>https://</strong> when you connect.<?php endif; ?>
      Press <em>Reconnect</em> after fixing it.
    </div>
  <?php endif; ?>
  <div class="tg-actions">
    <form method="POST"><?= CSRF::field() ?><input type="hidden" name="_action" value="reconnect"><button class="btn btn-secondary btn-sm" type="submit">Reconnect</button></form>
    <form method="POST" onsubmit="return confirm('Disconnect the bot? All linked chats stop getting alerts.');"><?= CSRF::field() ?><input type="hidden" name="_action" value="disconnect"><button class="btn btn-ghost btn-sm tg-danger" type="submit">Disconnect</button></form>
  </div>
  <?php endif; ?>
</section>

<?php if ($connected): ?>
<!-- ── 2. Who gets alerts ───────────────────────────────────── -->
<section class="card tg-card" aria-labelledby="tg-2">
  <h2 class="tg-h2" id="tg-2"><span class="tg-step <?= $chats ? 'is-done' : '' ?>"><?= $chats ? '✓' : '2' ?></span> Who gets the alerts</h2>

  <?php if ($chats): ?>
  <ul class="tg-chats">
    <?php foreach ($chats as $id => $c): ?>
    <li>
      <div>
        <strong><?= $h($c['name'] ?? $id) ?></strong>
        <span class="tg-note"><?= ($c['type'] ?? 'private') === 'private' ? 'Person' : 'Group' ?> · linked <?= Telegram::time((int)($c['linked_at'] ?? time()), 'd M Y') ?></span>
      </div>
      <form method="POST" onsubmit="return confirm('Stop sending alerts to <?= $h(addslashes((string)($c['name'] ?? ''))) ?>?');">
        <?= CSRF::field() ?><input type="hidden" name="_action" value="unlink"><input type="hidden" name="chat_id" value="<?= $h($id) ?>">
        <button class="btn btn-ghost btn-sm tg-danger" type="submit">Remove</button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php else: ?>
  <p class="tg-help">No one is linked yet, so nothing is sent. Link your own phone first.</p>
  <?php endif; ?>

  <?php if ($tgLink): ?>
  <div class="tg-linkbox" role="status">
    <p class="tg-linkbox-title">On the phone that should get alerts:</p>
    <div class="tg-actions">
      <a class="btn btn-primary" href="https://t.me/<?= $h($bot) ?>?start=<?= $h($tgLink['code']) ?>" target="_blank" rel="noopener">Open in Telegram and press Start</a>
      <a class="btn btn-secondary" href="https://t.me/<?= $h($bot) ?>?startgroup=<?= $h($tgLink['code']) ?>" target="_blank" rel="noopener">Add to a group instead</a>
    </div>
    <p class="tg-note">Or send <code>/link <?= $h($tgLink['code']) ?></code> to <strong>@<?= $h($bot) ?></strong>.
      The code works once, until <?= Telegram::time((int)$tgLink['expires'], 'H:i') ?>. Then reload this page to see the chat listed.</p>
  </div>
  <?php endif; ?>

  <div class="tg-actions">
    <form method="POST"><?= CSRF::field() ?><input type="hidden" name="_action" value="link_code">
      <button class="btn <?= $chats || $tgLink ? 'btn-secondary' : 'btn-primary' ?>" type="submit"><?= $tgLink ? 'New code' : 'Link a phone or group' ?></button>
    </form>
    <?php if ($chats): ?>
    <form method="POST"><?= CSRF::field() ?><input type="hidden" name="_action" value="test">
      <button class="btn btn-ghost" type="submit">Send a test message</button>
    </form>
    <?php endif; ?>
  </div>
</section>

<!-- ── 3. What to send ──────────────────────────────────────── -->
<section class="card tg-card" aria-labelledby="tg-3">
  <h2 class="tg-h2" id="tg-3"><span class="tg-step">3</span> What to send</h2>
  <form method="POST">
    <?= CSRF::field() ?>
    <input type="hidden" name="_action" value="alerts">
    <ul class="tg-alerts">
      <?php foreach (Telegram::ALERTS as $key => [$label, $desc]): ?>
      <li>
        <label class="tg-check">
          <input type="checkbox" name="alert[<?= $key ?>]" value="1" <?= !empty($alerts[$key]) ? 'checked' : '' ?>>
          <span><strong><?= $h($label) ?></strong><span class="tg-note"><?= $h($desc) ?></span></span>
        </label>
        <?php if ($key === 'daily'): ?>
        <label class="tg-time">at <input type="time" name="daily_time" value="<?= $h($tg['daily_time'] ?? '07:00') ?>" class="form-control"> <span class="tg-note">Ghana time</span></label>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <button class="btn btn-primary" type="submit">Save choices</button>
  </form>
  <?php if ($chats): ?>
  <form method="POST" class="tg-inline"><?= CSRF::field() ?><input type="hidden" name="_action" value="summary_now">
    <button class="btn btn-ghost btn-sm" type="submit">Send the morning summary now</button>
  </form>
  <?php endif; ?>
</section>

<!-- ── 4. Cron job ──────────────────────────────────────────── -->
<section class="card tg-card" aria-labelledby="tg-4">
  <h2 class="tg-h2" id="tg-4"><span class="tg-step <?= $cronOk ? 'is-done' : '' ?>"><?= $cronOk ? '✓' : '4' ?></span> Timed messages (one-time setup)</h2>
  <p class="tg-help">Errors and deploys are sent straight away. The <strong>morning summary</strong> and the <strong>activity digest</strong> need a cron job that runs every 10 minutes. Add it once:</p>
  <ol class="tg-howto">
    <li>In cPanel, open <strong>Cron Jobs</strong> and go to <em>Add New Cron Job</em>.</li>
    <li>Under <em>Common Settings</em>, choose <strong>Once Per Ten Minutes</strong>.</li>
    <li>Copy this into <em>Command</em> and press <strong>Add New Cron Job</strong>:</li>
  </ol>
  <div class="tg-code">
    <code id="tg-cron"><?= $h($tgCronLine) ?></code>
    <button type="button" class="btn btn-secondary btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('tg-cron').textContent).then(() => { this.textContent = 'Copied'; })">Copy</button>
  </div>
  <?php if ($cronOk): ?>
    <p class="tg-line tg-good">The cron job is running: last run <?= $ago($cronAge) ?>.</p>
  <?php elseif ($cronAge !== null): ?>
    <p class="tg-warn">The cron job last ran <?= $ago($cronAge) ?>. Check that it is still listed in cPanel → Cron Jobs.</p>
  <?php else: ?>
    <p class="<?= $needsCron ? 'tg-warn' : 'tg-help' ?>">The cron job has not run yet<?= $needsCron ? ', so the morning summary and activity digest are not being sent' : '' ?>. This page shows a tick once it has.</p>
  <?php endif; ?>
</section>

<!-- ── Commands ─────────────────────────────────────────────── -->
<section class="card tg-card" aria-labelledby="tg-cmd">
  <h2 class="tg-h2" id="tg-cmd">What you can ask the bot</h2>
  <ul class="tg-cmds">
    <?php foreach (Telegram::COMMANDS as $cmd => $desc): ?>
    <li><code><?= $h($cmd) ?></code> <?= $h($desc) ?></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<style>
.tg-head { margin-bottom:1.25rem; }
.tg-title { margin:0; font-size:var(--text-2xl); font-weight:800; letter-spacing:-0.03em; color:var(--clr-text); }
.tg-sub { margin:.25rem 0 0; max-width:680px; font-size:var(--text-sm); color:var(--clr-text-muted); }
.tg-card { margin-bottom:1.25rem; padding:1.25rem 1.5rem; }
.tg-h2 { display:flex; align-items:center; gap:.6rem; margin:0 0 .9rem; font-size:var(--text-lg); font-weight:700; color:var(--clr-text); }
.tg-step { display:inline-flex; align-items:center; justify-content:center; width:28px; height:28px; border-radius:50%; flex-shrink:0;
           background:var(--clr-primary-50, #f5f3ff); color:var(--clr-primary-700, #6d28d9); font-size:14px; font-weight:800; }
.tg-step.is-done { background:var(--clr-success-bg); color:#047857; }
.tg-help { margin:0 0 .9rem; font-size:var(--text-sm); line-height:1.6; color:var(--clr-text-muted); }
.tg-line { margin:0 0 .5rem; font-size:var(--text-sm); }
.tg-good { color:#047857; font-weight:600; }
.tg-warn { margin:.25rem 0 .9rem; padding:.7rem .9rem; border-radius:var(--radius-md); background:var(--clr-warning-bg); color:#92400e; font-size:var(--text-sm); line-height:1.55; }
.tg-warn code { overflow-wrap:anywhere; }
.tg-note { display:block; margin-top:.2rem; font-size:12.5px; color:var(--clr-text-muted); line-height:1.5; }
.tg-howto { margin:0 0 1rem; padding-left:1.4rem; list-style:decimal; font-size:var(--text-sm); line-height:1.7; color:var(--clr-text); }
.tg-howto li::marker { font-weight:700; color:var(--clr-primary-700, #6d28d9); }
.tg-form { max-width:560px; }
.tg-row { display:flex; gap:.5rem; }
.tg-row .form-control { flex:1; min-width:0; font-family:var(--font-mono); }
.tg-actions { display:flex; flex-wrap:wrap; gap:.5rem; margin-top:.75rem; }
.tg-actions form { margin:0; }
.tg-danger { color:var(--clr-danger) !important; }
.tg-chats { list-style:none; margin:0 0 .5rem; padding:0; display:flex; flex-direction:column; gap:.5rem; }
.tg-chats li { display:flex; align-items:center; justify-content:space-between; gap:1rem; padding:.7rem .9rem; border:1px solid var(--clr-border); border-radius:var(--radius-md); }
.tg-chats form { margin:0; }
.tg-linkbox { margin:.75rem 0 .25rem; padding:1rem; border-radius:var(--radius-md); background:var(--clr-primary-50, #f5f3ff); border:1px solid var(--clr-primary-200, #ddd6fe); }
.tg-linkbox-title { margin:0 0 .25rem; font-weight:700; font-size:var(--text-sm); }
.tg-alerts { list-style:none; margin:0 0 1rem; padding:0; display:flex; flex-direction:column; gap:.75rem; }
.tg-alerts li { display:flex; align-items:flex-start; gap:.5rem 1.5rem; flex-wrap:wrap; }
.tg-check { display:flex; gap:.7rem; align-items:flex-start; cursor:pointer; font-size:var(--text-sm); max-width:560px; }
.tg-check input { width:20px; height:20px; margin-top:2px; flex-shrink:0; accent-color:var(--clr-primary); }
.tg-time { display:flex; align-items:center; gap:.5rem; font-size:var(--text-sm); }
.tg-time .form-control { width:auto; height:40px; }
.tg-time .tg-note { display:inline; margin:0; }
.tg-inline { margin:.75rem 0 0; }
.tg-code { display:flex; align-items:center; gap:.75rem; padding:.75rem .9rem; border-radius:var(--radius-md); background:var(--clr-surface-2); border:1px solid var(--clr-border); margin-bottom:.75rem; }
.tg-code code { flex:1; min-width:0; font-family:var(--font-mono); font-size:12.5px; overflow-wrap:anywhere; }
.tg-cmds { list-style:none; margin:0; padding:0; display:grid; gap:.4rem; font-size:var(--text-sm); }
.tg-cmds li { display:grid; grid-template-columns:88px 1fr; gap:.5rem; }
.tg-cmds code { font-weight:700; color:var(--clr-primary-700, #6d28d9); }
@media (max-width: 640px) {
  .tg-row { flex-direction:column; }
  .tg-row .btn { width:100%; justify-content:center; }
  .tg-code { flex-direction:column; align-items:stretch; }
}
</style>

<?php include __DIR__ . '/../layout/footer.php'; ?>
