<?php
/**
 * Sidebar Layout Partial — Dynamic Branding
 */
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$role = Session::role();
$base = defined('APP_BASE') ? APP_BASE : '';

$managedClass = null;
if ($role === 'teacher') {
    $managedClass = DB::queryOne(
        "SELECT c.id, c.class_name, c.section FROM classes c 
         JOIN class_teachers ct ON ct.class_id = c.id 
         WHERE ct.teacher_id = ? LIMIT 1",
        [Session::userId()]
    );
}

if (!function_exists('navActive')) {
    function navActive(string $path, bool $exact = false): string {
        global $currentPath;
        if ($exact) {
            return ($currentPath === $path) ? ' active' : '';
        }
        return (str_starts_with($currentPath, $path)) ? ' active' : '';
    }
}
?>
<nav class="sidebar" id="sidebar" aria-label="Main navigation">
  <!-- Mobile close button -->
  <button
    class="sidebar-close"
    id="sidebar-close-btn"
    aria-label="Close navigation"
    onclick="Sidebar.close()"
  >
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
  </button>

  <!-- Logo / School brand -->
  <div class="sidebar-logo">
    <img src="<?= $base . Config::get('school_logo', '/assets/img/school-logo.png') ?>" alt="<?= htmlspecialchars(Config::get('school_name', 'Marabel SBA')) ?>">
    <div>
      <div class="school-name"><?= htmlspecialchars(Config::get('school_name', 'Mirabel SBA')) ?></div>
      <div class="school-sub"><?= htmlspecialchars(Config::get('school_tagline', 'SBA System')) ?></div>
    </div>
  </div>

  <div class="sidebar-nav">

    <?php if (Session::role() === 'admin'): ?>
    <!-- ── Admin Navigation ─────────────────────────────── -->
    <div class="nav-section-label">Overview</div>
    <a href="<?= $base ?>/admin" class="nav-item<?= navActive($base . '/admin', true) ?>" aria-label="Dashboard">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
      Dashboard
    </a>

    <div class="nav-section-label">Academic</div>
    <a href="<?= $base ?>/admin/years"    class="nav-item<?= navActive($base . '/admin/years') ?: navActive($base . '/admin/transition') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
      Academic Years & Terms
    </a>
    <a href="<?= $base ?>/admin/classes"  class="nav-item<?= navActive($base . '/admin/classes') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
      Classrooms
    </a>
    <a href="<?= $base ?>/admin/subjects" class="nav-item<?= navActive($base . '/admin/subjects') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
      Subjects
    </a>
    <a href="<?= $base ?>/teacher/scores" class="nav-item<?= navActive($base . '/teacher/scores') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
      Enter Scores
    </a>
    <a href="<?= $base ?>/admin/assessments" class="nav-item<?= navActive($base . '/admin/assessments') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
      Speed Tests &amp; Mocks
    </a>

    <div class="nav-section-label">People</div>
    <a href="<?= $base ?>/admin/teachers" class="nav-item<?= navActive($base . '/admin/teachers') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
      Teachers
    </a>
    <a href="<?= $base ?>/admin/students" class="nav-item<?= navActive($base . '/admin/students') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
      Students
    </a>
    <a href="<?= $base ?>/admin/import" class="nav-item<?= navActive($base . '/admin/import', true) ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
      Import Students
    </a>

    <div class="nav-section-label">Reports</div>
    <a href="<?= $base ?>/admin/export" class="nav-item<?= navActive($base . '/admin/export') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      Data Export
    </a>
    <a href="<?= $base ?>/admin/remarks" class="nav-item<?= navActive($base . '/admin/remarks') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
      Headteacher Remarks
    </a>
    <a href="<?= $base ?>/admin/publish" class="nav-item<?= navActive($base . '/admin/publish') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      Publish Reports
    </a>
    <a href="<?= $base ?>/admin/promotions" class="nav-item<?= navActive($base . '/admin/promotions') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
      Promotions
    </a>

    <div class="nav-section-label">Communication</div>
    <a href="<?= $base ?>/admin/sms" class="nav-item<?= navActive($base . '/admin/sms') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
      SMS Centre
    </a>
    
    <div class="nav-section-label">Settings</div>
    <a href="<?= $base ?>/admin/settings" class="nav-item<?= navActive($base . '/admin/settings') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
      School Settings
    </a>
    <a href="<?= $base ?>/admin/system-check" class="nav-item<?= navActive($base . '/admin/system-check') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"/></svg>
      System Check
    </a>
    <a href="<?= $base ?>/admin/telegram" class="nav-item<?= navActive($base . '/admin/telegram') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/></svg>
      Telegram Alerts
    </a>

    <?php elseif (Session::role() === 'teacher'): ?>
    <!-- ── Teacher Navigation ───────────────────────────── -->
    <div class="nav-section-label">Overview</div>
    <a href="<?= $base ?>/teacher" class="nav-item<?= navActive($base . '/teacher', true) ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
      My Dashboard
    </a>

    <?php if ($managedClass): ?>
    <div class="nav-section-label">Class Management</div>
    <a href="<?= $base ?>/teacher/class?id=<?= $managedClass['id'] ?>" class="nav-item<?= navActive($base . '/teacher/class') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
      Manage Class
    </a>
    <a href="<?= $base ?>/admin/promotions" class="nav-item<?= navActive($base . '/admin/promotions') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
      Promotions
    </a>
    <?php endif; ?>

    <div class="nav-section-label">Score Entry</div>
    <a href="<?= $base ?>/teacher/scores" class="nav-item<?= navActive($base . '/teacher/scores') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
      Enter Scores
    </a>
    <a href="<?= $base ?>/teacher/import" class="nav-item<?= navActive($base . '/teacher/import') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
      Import from Excel
    </a>
    <a href="<?= $base ?>/teacher/assessments" class="nav-item<?= navActive($base . '/teacher/assessments') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
      Speed Tests &amp; Mocks
    </a>

    <?php elseif (Session::role() === 'parent'): ?>
    <!-- ── Parent Navigation ────────────────────────────── -->
    <div class="nav-section-label">My Children</div>
    <a href="<?= $base ?>/parent" class="nav-item<?= navActive($base . '/parent') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
      Dashboard
    </a>

    <?php elseif (Session::role() === 'student'): ?>
    <!-- ── Student Navigation ───────────────────────────── -->
    <div class="nav-section-label">My Results</div>
    <a href="<?= $base ?>/student" class="nav-item<?= navActive($base . '/student') ?>">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
      My Report Card
    </a>
    <?php endif; ?>

  </div><!-- /sidebar-nav -->

  <!-- User footer -->
  <!-- PWA Install Button (Unobtrusive: only shows when browser supports install) -->
  <div id="pwa-install-container" style="display:none; padding: 0.5rem 0.85rem; margin-top: auto;">
    <button id="pwa-install-btn" type="button" class="w-full flex items-center justify-center gap-2 py-2 px-3 rounded-lg text-xs font-bold text-white transition hover:bg-white/20" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.2); cursor:pointer;">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="15" height="15"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      Install App
    </button>
  </div>

  <div class="sidebar-footer">
    <a href="<?= $base ?>/profile/password" class="user-avatar" aria-label="Change Password" style="display:flex; align-items:center; justify-content:center; text-decoration:none;">
      <?= strtoupper(substr(Session::get('user_name', '?'), 0, 1)) ?>
    </a>
    <div class="user-info">
      <div class="user-name"><?= htmlspecialchars(Session::get('user_name', 'User')) ?></div>
      <div class="user-role"><?= ucfirst(Session::role() ?? '') ?></div>
    </div>
    <a href="<?= $base ?>/profile/password" title="Change Password"
       class="p-2 text-gray-400 hover:text-white transition-colors"
       style="display:flex; align-items:center;">
       <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="18" height="18"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
    </a>
    <button
      id="logout-trigger"
      onclick="LogoutModal.open()"
      title="Sign out"
      aria-label="Open sign out confirmation"
      style="background:none;border:none;cursor:pointer;padding:4px;border-radius:6px;color:rgba(255,255,255,.5);transition:color .15s,background .15s;display:flex;align-items:center;"
      onmouseenter="this.style.color='#fca5a5';this.style.background='rgba(239,68,68,.15)'"
      onmouseleave="this.style.color='rgba(255,255,255,.5)';this.style.background='none'"
    >
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="18" height="18"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
    </button>
  </div>
</nav>

<!-- Sidebar backdrop (created by JS but we pre-declare for clarity) -->
<div id="sidebar-backdrop" class="sidebar-backdrop" aria-hidden="true"></div>

<!-- ── Logout Confirmation Modal ──────────────────────────────── -->
<style>
  .logout-overlay {
    position: fixed; inset: 0; z-index: 9000;
    background: rgba(9, 9, 11, 0.55);
    backdrop-filter: blur(4px);
    display: flex; align-items: center; justify-content: center;
    padding: 1rem;
    opacity: 0; visibility: hidden;
    transition: opacity .22s ease, visibility .22s ease;
  }
  .logout-overlay.open { opacity: 1; visibility: visible; }
  .logout-dialog {
    background: var(--clr-surface, #fff);
    border-radius: 18px;
    box-shadow: 0 24px 64px rgba(0,0,0,.22), 0 2px 8px rgba(0,0,0,.08);
    padding: 2rem;
    width: 100%; max-width: 380px;
    transform: scale(.93) translateY(12px);
    transition: transform .24s cubic-bezier(.34,1.56,.64,1);
    border: 1px solid var(--clr-border, #e5e7eb);
  }
  .logout-overlay.open .logout-dialog { transform: scale(1) translateY(0); }
  .logout-icon-ring {
    width: 60px; height: 60px;
    border-radius: 50%;
    background: rgba(239,68,68,.1);
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 1.25rem;
  }
  .logout-title {
    font-size: 1.125rem; font-weight: 800;
    text-align: center; color: var(--clr-text, #111);
    margin-bottom: .4rem;
  }
  .logout-sub {
    text-align: center; font-size: .875rem;
    color: var(--clr-text-muted, #6b7280);
    margin-bottom: 1.75rem;
    line-height: 1.55;
  }
  .logout-user-chip {
    display: inline-flex; align-items: center; gap: 6px;
    background: var(--clr-surface-2, #f3f4f6);
    border: 1px solid var(--clr-border, #e5e7eb);
    border-radius: 99px;
    padding: 3px 10px 3px 5px;
    font-weight: 700; font-size: .8rem; color: var(--clr-text, #111);
  }
  .logout-user-chip-avatar {
    width: 22px; height: 22px; border-radius: 50%;
    background: var(--clr-primary, #692bc4);
    color: #fff; font-size: 10px; font-weight: 800;
    display: flex; align-items: center; justify-content: center;
  }
  .logout-actions {
    display: grid; grid-template-columns: 1fr 1fr; gap: .75rem;
  }
  .logout-cancel-btn {
    padding: .7rem 1rem;
    border-radius: 10px;
    border: 1.5px solid var(--clr-border, #e5e7eb);
    background: var(--clr-surface, #fff);
    font-weight: 700; font-size: .875rem;
    color: var(--clr-text, #111);
    cursor: pointer;
    transition: background .15s, border-color .15s;
  }
  .logout-cancel-btn:hover { background: var(--clr-surface-2, #f3f4f6); border-color: #d1d5db; }
  .logout-confirm-btn {
    padding: .7rem 1rem;
    border-radius: 10px;
    border: none;
    background: #dc2626;
    color: #fff;
    font-weight: 700; font-size: .875rem;
    cursor: pointer;
    display: flex; align-items: center; justify-content: center; gap: 6px;
    transition: background .15s, transform .1s;
  }
  .logout-confirm-btn:hover { background: #b91c1c; }
  .logout-confirm-btn:active { transform: scale(.96); }
</style>

<div id="logout-overlay" class="logout-overlay" role="dialog" aria-modal="true" aria-labelledby="logout-dialog-title" onclick="LogoutModal.onBackdrop(event)">
  <div class="logout-dialog">

    <div class="logout-icon-ring">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="#dc2626" stroke-width="2" width="28" height="28">
        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
      </svg>
    </div>

    <div class="logout-title" id="logout-dialog-title">Sign out?</div>
    <div class="logout-sub">
      You're signed in as&nbsp;
      <span class="logout-user-chip">
        <span class="logout-user-chip-avatar"><?= strtoupper(substr(Session::get('user_name', '?'), 0, 1)) ?></span>
        <?= htmlspecialchars(Session::get('user_name', 'User')) ?>
      </span>
      <br><br>Any unsaved changes will be lost.
    </div>

    <div class="logout-actions">
      <button class="logout-cancel-btn" onclick="LogoutModal.close()" id="logout-cancel-btn">
        Cancel
      </button>
      <a href="<?= $base ?>/logout" class="logout-confirm-btn" id="logout-confirm-btn">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" width="15" height="15">
          <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
        </svg>
        Sign Out
      </a>
    </div>

  </div>
</div>

<?php if ($role && $role !== 'admin'): ?>
<!-- ════════════════════════════════════════════════════════
     MOBILE-FIRST BOTTOM NAVIGATION TAB BAR (App Experience)
══════════════════════════════════════════════════════════ -->
<nav class="mobile-bottom-nav" id="mobile-bottom-nav" aria-label="Mobile Navigation">
  <?php if ($role === 'teacher'): ?>
    <!-- 1. Dashboard -->
    <a href="<?= $base ?>/teacher" class="bottom-nav-item<?= navActive($base . '/teacher', true) ?>">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>
      </svg>
      <span>Home</span>
    </a>

    <!-- 2. Score Entry -->
    <a href="<?= $base ?>/teacher/scores" class="bottom-nav-item<?= navActive($base . '/teacher/scores') ?>">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
      </svg>
      <span>Scores</span>
    </a>

    <!-- 3. Managed Class or Excel Import -->
    <?php if (!empty($managedClass)): ?>
    <a href="<?= $base ?>/teacher/class?id=<?= (int)$managedClass['id'] ?>" class="bottom-nav-item<?= navActive($base . '/teacher/class') ?>">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
      </svg>
      <span>My Class</span>
    </a>
    <?php else: ?>
    <a href="<?= $base ?>/teacher/import" class="bottom-nav-item<?= navActive($base . '/teacher/import') ?>">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
      </svg>
      <span>Import</span>
    </a>
    <?php endif; ?>

    <!-- 4. More Sheet Trigger -->
    <button type="button" class="bottom-nav-item" id="bottom-more-trigger" onclick="BottomSheet.open()" aria-label="Open more options">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/><circle cx="5" cy="12" r="1.5"/>
      </svg>
      <span>More</span>
    </button>

  <?php elseif ($role === 'parent'): ?>
    <!-- Parent Navigation Tabs -->
    <a href="<?= $base ?>/parent" class="bottom-nav-item<?= navActive($base . '/parent') ?>">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
      </svg>
      <span>Children</span>
    </a>

    <a href="<?= $base ?>/profile/password" class="bottom-nav-item<?= navActive($base . '/profile/password') ?>">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
      </svg>
      <span>Password</span>
    </a>

    <button type="button" class="bottom-nav-item" onclick="BottomSheet.open()" aria-label="Open account options">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/><circle cx="5" cy="12" r="1.5"/>
      </svg>
      <span>Account</span>
    </button>

  <?php elseif ($role === 'student'): ?>
    <!-- Student Navigation Tabs -->
    <a href="<?= $base ?>/student" class="bottom-nav-item<?= navActive($base . '/student') ?>">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
      </svg>
      <span>Results</span>
    </a>

    <a href="<?= $base ?>/profile/password" class="bottom-nav-item<?= navActive($base . '/profile/password') ?>">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
      </svg>
      <span>Password</span>
    </a>

    <button type="button" class="bottom-nav-item" onclick="BottomSheet.open()" aria-label="Open account options">
      <svg class="nav-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/><circle cx="5" cy="12" r="1.5"/>
      </svg>
      <span>Account</span>
    </button>
  <?php endif; ?>
</nav>

<!-- ── Slide-up Bottom Sheet (Action Sheet for More / Account) ── -->
<div id="bottom-sheet-overlay" class="bottom-sheet-overlay" onclick="BottomSheet.onBackdrop(event)" role="dialog" aria-modal="true" aria-label="More navigation options">
  <div class="bottom-sheet" id="bottom-sheet">
    <div class="sheet-handle"></div>

    <!-- User Profile Header -->
    <div style="display:flex; align-items:center; gap:0.875rem; padding:0.25rem 0.5rem 1rem; border-bottom:1px solid var(--clr-border, #e2e8f0); margin-bottom:0.75rem;">
      <div style="width:42px; height:42px; border-radius:50%; background:var(--clr-primary, #9633cc); color:#ffffff; font-weight:800; font-size:16px; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
        <?= strtoupper(substr(Session::get('user_name', '?'), 0, 1)) ?>
      </div>
      <div style="flex:1; min-width:0;">
        <div style="font-weight:800; font-size:15px; color:var(--clr-text, #0f172a); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
          <?= htmlspecialchars(Session::get('user_name', 'User')) ?>
        </div>
        <div style="display:flex; align-items:center; gap:0.5rem; margin-top:2px;">
          <span style="font-size:11px; font-weight:700; color:var(--clr-primary, #9633cc); background:rgba(150,51,204,0.1); padding:2px 8px; border-radius:99px; text-transform:uppercase;">
            <?= ucfirst($role ?? '') ?>
          </span>
          <?php if (!empty($managedClass)): ?>
          <span style="font-size:11px; color:var(--clr-text-muted, #64748b);">
            <?= htmlspecialchars($managedClass['class_name'] . ($managedClass['section'] ? ' ' . $managedClass['section'] : '')) ?>
          </span>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Sheet Menu Actions -->
    <div style="display:flex; flex-direction:column; gap:0.25rem;">
      <?php if ($role === 'teacher'): ?>
        <?php if (!empty($managedClass)): ?>
        <a href="<?= $base ?>/admin/promotions" class="sheet-item" onclick="BottomSheet.close()">
          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
          <span>Student Promotions</span>
        </a>
        <a href="<?= $base ?>/teacher/import" class="sheet-item" onclick="BottomSheet.close()">
          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
          <span>Import Scores (Excel)</span>
        </a>
        <?php endif; ?>
        <a href="<?= $base ?>/teacher/assessments" class="sheet-item" onclick="BottomSheet.close()">
          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
          <span>Speed Tests &amp; Mocks</span>
        </a>
      <?php endif; ?>

      <!-- Shared: Change Password -->
      <a href="<?= $base ?>/profile/password" class="sheet-item" onclick="BottomSheet.close()">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
        <span>Change Password</span>
      </a>

      <!-- Shared: Install App button (shown when installable) -->
      <button type="button" id="sheet-pwa-install-btn" class="sheet-item" style="display:none; width:100%; border:none; background:none; text-align:left; cursor:pointer;" onclick="BottomSheet.close(); document.getElementById('pwa-install-btn')?.click();">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
        <span>Install App</span>
      </button>

      <!-- Shared: Sign Out -->
      <button type="button" class="sheet-item danger" style="width:100%; border:none; background:none; text-align:left; cursor:pointer;" onclick="BottomSheet.close(); LogoutModal.open();">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="20" height="20"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
        <span>Sign Out</span>
      </button>
    </div>

    <!-- Sheet Dismiss button -->
    <div style="margin-top:1rem; padding-top:0.75rem; border-top:1px solid var(--clr-border, #e2e8f0);">
      <button type="button" class="btn btn-ghost" style="width:100%; justify-content:center; border-radius:12px; font-weight:700;" onclick="BottomSheet.close()">
        Close
      </button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const LogoutModal = {
  open() {
    const overlay = document.getElementById('logout-overlay');
    overlay.classList.add('open');
    // Focus Cancel by default — safe, prevents accidental confirm
    setTimeout(() => document.getElementById('logout-cancel-btn')?.focus(), 50);
    document.addEventListener('keydown', LogoutModal._onKey);
  },
  close() {
    document.getElementById('logout-overlay').classList.remove('open');
    document.removeEventListener('keydown', LogoutModal._onKey);
    document.getElementById('logout-trigger')?.focus();
  },
  onBackdrop(e) {
    // Only close if clicking the dark overlay itself, not the dialog
    if (e.target === document.getElementById('logout-overlay')) LogoutModal.close();
  },
  _onKey(e) {
    if (e.key === 'Escape') LogoutModal.close();
    // Tab trap inside dialog
    if (e.key === 'Tab') {
      const focusable = document.getElementById('logout-overlay').querySelectorAll('button, a[href]');
      const first = focusable[0], last = focusable[focusable.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  }
};

// Bottom Sheet Controller
const BottomSheet = {
  open() {
    const el = document.getElementById('bottom-sheet-overlay');
    if (!el) return;
    el.classList.add('open');
    document.body.style.overflow = 'hidden';
    if (typeof pwaDeferredPrompt !== 'undefined' && pwaDeferredPrompt) {
      const btn = document.getElementById('sheet-pwa-install-btn');
      if (btn) btn.style.display = 'flex';
    }
  },
  close() {
    const el = document.getElementById('bottom-sheet-overlay');
    if (!el) return;
    el.classList.remove('open');
    document.body.style.overflow = '';
  },
  onBackdrop(e) {
    if (e.target === document.getElementById('bottom-sheet-overlay')) {
      BottomSheet.close();
    }
  }
};

window.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') BottomSheet.close();
});

// PWA Install Prompt Handler
let pwaDeferredPrompt;
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault();
  pwaDeferredPrompt = e;
  const container = document.getElementById('pwa-install-container');
  if (container) container.style.display = 'block';
  const sheetBtn = document.getElementById('sheet-pwa-install-btn');
  if (sheetBtn) sheetBtn.style.display = 'flex';
});

document.getElementById('pwa-install-btn')?.addEventListener('click', async () => {
  if (pwaDeferredPrompt) {
    pwaDeferredPrompt.prompt();
    const { outcome } = await pwaDeferredPrompt.userChoice;
    if (outcome === 'accepted') {
      const container = document.getElementById('pwa-install-container');
      if (container) container.style.display = 'none';
      const sheetBtn = document.getElementById('sheet-pwa-install-btn');
      if (sheetBtn) sheetBtn.style.display = 'none';
    }
    pwaDeferredPrompt = null;
  }
});

window.addEventListener('appinstalled', () => {
  const container = document.getElementById('pwa-install-container');
  if (container) container.style.display = 'none';
  const sheetBtn = document.getElementById('sheet-pwa-install-btn');
  if (sheetBtn) sheetBtn.style.display = 'none';
});
</script>
