<?php
/**
 * Shared UI for the remark pages (class teacher + headteacher):
 *   remark_icon()          small inline icon set
 *   remark_assets()        stylesheet + script tags (cache-busted)
 *   render_remark_picker() the quick-remark sheet / dialog markup
 *
 * The behaviour lives in assets/js/remarks.js (RemarkSheet.init).
 */

if (!function_exists('remark_icon')) {
    /** Heroicons outline paths, rendered as decorative inline SVG. */
    function remark_icon(string $name, int $size = 18): string {
        static $paths = [
            'remark'  => 'M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 0 1 .865-.501 48.172 48.172 0 0 0 3.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z',
            'bookmark'=> 'M17.593 3.322c1.1.128 1.907 1.077 1.907 2.185V21L12 17.25 4.5 21V5.507c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0 1 11.186 0Z',
            'eye'     => 'M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178ZM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
            'back'    => 'M15.75 19.5 8.25 12l7.5-7.5',
            'next'    => 'm8.25 4.5 7.5 7.5-7.5 7.5',
            'close'   => 'M6 18 18 6M6 6l12 12',
            'search'  => 'm21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z',
            'pencil'  => 'm16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10',
            'lock'    => 'M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z',
            'info'    => 'm11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z',
            'class'   => 'M4.26 10.147a60.438 60.438 0 0 0-.491 6.347A48.62 48.62 0 0 1 12 20.904a48.62 48.62 0 0 1 8.232-4.41 60.46 60.46 0 0 0-.491-6.347m-15.482 0a50.636 50.636 0 0 0-2.658-.813A59.906 59.906 0 0 1 12 3.493a59.903 59.903 0 0 1 10.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.717 50.717 0 0 1 12 13.489a50.702 50.702 0 0 1 7.74-3.342M6.75 15a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Zm0 0v-3.675A55.378 55.378 0 0 1 12 8.443m-7.007 11.55A5.981 5.981 0 0 0 6.75 15.75v-1.5',
        ];
        return '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" '
             . 'width="' . $size . '" height="' . $size . '" aria-hidden="true" focusable="false">'
             . '<path stroke-linecap="round" stroke-linejoin="round" d="' . $paths[$name] . '"/></svg>';
    }
}

if (!function_exists('remark_assets')) {
    /** <link>/<script> tags for the shared remark UI, versioned by file time. */
    function remark_assets(): string {
        $base = defined('APP_BASE') ? APP_BASE : '';
        $root = dirname(__DIR__, 2);
        $v = fn(string $rel) => (int)@filemtime($root . $rel);
        return '<link rel="stylesheet" href="' . $base . '/assets/css/remarks.css?v=' . $v('/assets/css/remarks.css') . '">'
             . '<script src="' . $base . '/assets/js/remarks.js?v=' . $v('/assets/js/remarks.js') . '"></script>';
    }
}

if (!function_exists('render_remark_picker')) {
    /**
     * Quick-remark picker: bottom sheet on phones, centred dialog on desktop.
     *
     * @param array<int, array{key: string, label: string, remarks: string[]}> $groups
     */
    function render_remark_picker(array $groups, string $savedLabel): void {
        $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        ?>
<div id="remark-picker" class="modal-backdrop" role="dialog" aria-modal="true"
     aria-labelledby="rp-title" aria-describedby="rp-for" style="display:none;"
     data-saved-label="<?= $h($savedLabel) ?>">
  <div class="modal rp-modal">
    <div class="modal-header rp-header">
      <div class="rp-heading">
        <h2 class="modal-title" id="rp-title" tabindex="-1">Choose a remark</h2>
        <p class="rp-for" id="rp-for">For <strong id="rp-student"></strong></p>
      </div>
      <button type="button" class="modal-close" data-rp-close aria-label="Close"><?= remark_icon('close', 20) ?></button>
    </div>

    <div class="rp-tools">
      <div class="rp-current" id="rp-current" hidden>
        <div class="rp-current-label">Current remark</div>
        <p class="rp-current-text" id="rp-current-text"></p>
        <div class="rp-mode" role="radiogroup" aria-label="What should happen when you choose a remark">
          <label class="rp-mode-opt"><input type="radio" name="rp-mode" value="replace" checked> Replace it</label>
          <label class="rp-mode-opt"><input type="radio" name="rp-mode" value="append"> Add to it</label>
        </div>
      </div>

      <div class="rp-search">
        <?= remark_icon('search', 18) ?>
        <input type="search" id="rp-search" placeholder="Search remarks, e.g. punctual" aria-label="Search remarks" autocomplete="off" enterkeyhint="search">
      </div>

      <div class="rp-chips" role="group" aria-label="Show remarks of type">
        <button type="button" class="rp-chip" data-group="all" aria-pressed="true">All</button>
        <?php foreach ($groups as $g): ?>
        <button type="button" class="rp-chip" data-group="<?= $h($g['key']) ?>" aria-pressed="false">
          <span class="rp-dot" data-tone="<?= $h($g['key']) ?>"></span><?= $h($g['label']) ?>
        </button>
        <?php endforeach; ?>
      </div>

      <p class="rp-msg" id="rp-msg" role="alert" hidden></p>
    </div>

    <div class="modal-body rp-body" id="rp-list">
      <?php foreach ($groups as $g): ?>
      <section class="rp-group" data-group="<?= $h($g['key']) ?>" aria-labelledby="rp-g-<?= $h($g['key']) ?>">
        <h3 class="rp-group-title" id="rp-g-<?= $h($g['key']) ?>">
          <span class="rp-dot" data-tone="<?= $h($g['key']) ?>"></span><?= $h($g['label']) ?>
        </h3>
        <ul class="rp-items">
          <?php foreach ($g['remarks'] as $r): ?>
          <li>
            <button type="button" class="rp-item" data-text="<?= $h($r) ?>">
              <span class="rp-item-text"><?= $h($r) ?></span>
              <span class="rp-item-current">Current</span>
              <span class="rp-item-go"><?= remark_icon('next', 16) ?></span>
            </button>
          </li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php endforeach; ?>
      <div class="rp-empty" id="rp-empty" hidden>
        <p>No ready-made remark matches “<span id="rp-empty-q"></span>”.</p>
        <p>Try another word, or write your own.</p>
      </div>
    </div>

    <div class="modal-footer rp-footer">
      <button type="button" class="btn btn-ghost rp-own" data-rp-own><?= remark_icon('pencil', 16) ?> Write my own instead</button>
    </div>
  </div>
</div>
        <?php
    }
}
