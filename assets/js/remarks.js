/**
 * RemarkSheet — shared behaviour for the remark pages
 * (class teacher's Attendance & Remarks, headteacher's Terminal Remarks).
 *
 *  - Autosaves every .manage-input in a .manage-row (debounced while typing,
 *    immediately on change), one request at a time per field.
 *  - Per-field status ("Saving… / ✓ Saved / Not saved + Try again"),
 *    a page-level indicator and progress counters.
 *  - The quick-remark picker (#remark-picker): groups, search, replace/append.
 *  - "Save to quick remarks" for remarks people type themselves.
 *
 * Markup contract (see templates/layout/remarks_ui.php):
 *   tr.manage-row[data-student-id][data-student-name]
 *     .manage-input[data-field][id]  + #<id>-status
 *     textarea[data-remark]          the remark box
 *     [data-action="pick"], [data-action="keep"], .mc-count
 *   #count-remarks/#bar-remarks, optional #count-att/#bar-att, #save-indicator
 *
 * Usage: RemarkSheet.init({ endpoint, csrf, maxLen, total, totalDays? })
 */
window.RemarkSheet = {
  init(options) {
    const CFG = Object.assign({ debounce: 1200, totalDays: null }, options);

    const $  = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
    const norm = s => String(s).toLowerCase().replace(/\s+/g, ' ').trim();

    const rows      = $$('.manage-row');
    const indicator = $('#save-indicator');

    // ── Saving ────────────────────────────────────────────────
    // One state per field: the last value the server accepted, plus a flag
    // so a value typed during a save is sent straight after it.
    const state   = new WeakMap();
    const failed  = new Set();
    const pending = new Set();
    let inFlight  = 0;
    let anySaved  = false;

    rows.forEach(row => $$('.manage-input', row).forEach(input => {
      state.set(input, { saved: input.value.trim(), saving: false, again: false, timer: null });
    }));

    function post(fields) {
      const fd = new FormData();
      Object.entries(fields).forEach(([k, v]) => fd.append(k, v));
      fd.append('_csrf_token', CFG.csrf);
      return fetch(CFG.endpoint, {
        method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      }).then(async res => {
        const text = await res.text();
        try { return JSON.parse(text); }
        catch { return { success: false, message: 'Your login may have expired. Reload the page and sign in again.' }; }
      }).catch(() => ({
        success: false,
        message: navigator.onLine === false ? 'You are offline. Reconnect, then try again.' : 'Connection problem.',
      }));
    }

    function setStatus(input, kind, message = '') {
      const el = document.getElementById(input.id + '-status');
      if (!el) return;
      clearTimeout(el._hide);
      input.classList.toggle('is-error', kind === 'error');
      input.setAttribute('aria-invalid', kind === 'error' ? 'true' : 'false');
      el.className = 'mc-status' + (kind ? ' mc-status-' + kind : '');
      el.replaceChildren();
      if (kind === 'saving') el.textContent = 'Saving…';
      if (kind === 'saved') {
        el.textContent = '✓ Saved';
        el._hide = setTimeout(() => { el.className = 'mc-status'; el.textContent = ''; }, 2500);
      }
      if (kind === 'error') {
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'mc-retry';
        retry.textContent = 'Try again';
        retry.addEventListener('click', () => saveField(input));
        el.append('Not saved. ' + message, retry);
      }
    }

    function showIndicator() {
      if (!indicator) return;
      let text, kind;
      if (inFlight > 0)      { kind = 'saving'; text = 'Saving…'; }
      else if (failed.size)  { kind = 'error';  text = failed.size === 1 ? '1 change not saved' : failed.size + ' changes not saved'; }
      else if (anySaved)     { kind = 'saved';  text = '✓ All changes saved'; }
      else return;
      indicator.dataset.state = kind;
      indicator.textContent = text;
      indicator.classList.add('is-visible');
    }

    function validate(input, value) {
      if (input.dataset.field === 'days_present' && value !== '' && CFG.totalDays !== null) {
        if (!/^\d+$/.test(value) || Number(value) > CFG.totalDays) {
          return 'Enter a whole number from 0 to ' + CFG.totalDays + '.';
        }
      }
      if (input.hasAttribute('data-remark') && value.length > CFG.maxLen) {
        return 'Keep the remark to ' + CFG.maxLen + ' characters or fewer.';
      }
      return null;
    }

    async function saveField(input) {
      const st = state.get(input);
      clearTimeout(st.timer);
      st.timer = null;
      pending.delete(input);
      if (st.saving) { st.again = true; return; }

      const value = input.value.trim();
      if (value === st.saved && !failed.has(input)) return;

      const problem = validate(input, value);
      if (problem) {
        failed.add(input);
        setStatus(input, 'error', problem);
        showIndicator();
        return;
      }

      st.saving = true;
      inFlight++;
      setStatus(input, 'saving');
      showIndicator();

      const row = input.closest('.manage-row');
      const result = await post({ student_id: row.dataset.studentId, field: input.dataset.field, value });

      st.saving = false;
      inFlight--;
      if (result.success) {
        st.saved = value;
        anySaved = true;
        failed.delete(input);
        setStatus(input, 'saved');
        updateProgress();
      } else {
        failed.add(input);
        setStatus(input, 'error', result.message || 'Please try again.');
      }
      if (st.again) { st.again = false; saveField(input); return; }
      showIndicator();
    }

    function scheduleSave(input) {
      const st = state.get(input);
      clearTimeout(st.timer);
      pending.add(input);
      st.timer = setTimeout(() => saveField(input), CFG.debounce);
    }

    function flushAll() { Array.from(pending).forEach(saveField); }

    // ── Progress counters ─────────────────────────────────────
    function setProgress(key, n) {
      const count = document.getElementById('count-' + key);
      const bar   = document.getElementById('bar-' + key);
      if (count) count.textContent = n;
      if (bar) bar.style.width = (CFG.total ? Math.round(n / CFG.total * 100) : 0) + '%';
    }

    function updateProgress() {
      let remarks = 0, att = 0;
      rows.forEach(row => {
        const ta = $('[data-remark]', row);
        const at = $('[data-field="days_present"]', row);
        if (ta && state.get(ta).saved !== '') remarks++;
        if (at && state.get(at).saved !== '') att++;
      });
      setProgress('remarks', remarks);
      setProgress('att', att);
    }

    // ── Remark box helpers ────────────────────────────────────
    const known = new Set($$('.rp-item').map(b => norm(b.dataset.text)));

    function grow(ta) {
      ta.style.height = 'auto';
      ta.style.height = Math.min(ta.scrollHeight + 3, 260) + 'px';
    }

    function refreshRemarkUi(ta) {
      const row = ta.closest('.manage-row');
      const v = ta.value.trim();
      const keep = $('[data-action="keep"]', row);
      if (keep && !keep.dataset.busy) keep.hidden = v.length < 10 || known.has(norm(v));
      const count = $('.mc-count', row);
      if (count) {
        const left = CFG.maxLen - ta.value.length;
        count.textContent = left <= 50 ? left + ' characters left' : '';
        count.classList.toggle('is-low', left <= 20);
      }
    }

    function flash(ta) {
      ta.classList.add('is-flash');
      setTimeout(() => ta.classList.remove('is-flash'), 700);
    }

    // ── Wire up each row ──────────────────────────────────────
    rows.forEach(row => {
      $$('.manage-input', row).forEach(input => {
        input.addEventListener('input', () => {
          if (input.classList.contains('is-error')) setStatus(input, null);
          if (input.hasAttribute('data-remark')) { grow(input); refreshRemarkUi(input); }
          scheduleSave(input);
        });
        input.addEventListener('change', () => saveField(input));
      });

      const ta = $('[data-remark]', row);
      if (!ta) return;
      grow(ta);
      refreshRemarkUi(ta);

      const pick = $('[data-action="pick"]', row);
      const keep = $('[data-action="keep"]', row);
      if (pick) pick.addEventListener('click', e => openPicker(e.currentTarget));
      if (keep) keep.addEventListener('click', e => keepRemark(e.currentTarget, ta));
    });

    window.addEventListener('resize', () => $$('[data-remark]').forEach(grow));

    // Save straight away if the user switches apps or leaves the page
    document.addEventListener('visibilitychange', () => { if (document.hidden) flushAll(); });
    window.addEventListener('beforeunload', e => {
      if (inFlight > 0 || pending.size > 0) { flushAll(); e.preventDefault(); e.returnValue = ''; }
    });

    // ── "Save to quick remarks" ───────────────────────────────
    async function keepRemark(btn, ta) {
      const text = ta.value.trim();
      if (!text) return;
      const label = $('.mc-keep-text', btn);
      btn.dataset.busy = '1';
      btn.disabled = true;
      label.textContent = 'Saving…';

      const result = await post({ student_id: 0, field: 'save_predefined', value: text });
      btn.disabled = false;

      if (result.success) {
        known.add(norm(text));
        addSavedRemark(text);
        label.textContent = '✓ Added to quick remarks';
        setTimeout(() => {
          delete btn.dataset.busy;
          label.textContent = 'Save to quick remarks';
          refreshRemarkUi(ta);
        }, 2200);
      } else {
        delete btn.dataset.busy;
        label.textContent = 'Save to quick remarks';
        setStatus(ta, 'error', result.message || 'Could not add it to quick remarks.');
      }
    }

    // ── Quick-remark picker ───────────────────────────────────
    const picker = $('#remark-picker');
    if (!picker) return;
    // <main> keeps a transform from its fade-in animation, which would pin a
    // fixed-position dialog to the page instead of the screen. Lift it out.
    document.body.appendChild(picker);

    const list   = $('#rp-list');
    const search = $('#rp-search');
    const msg    = $('#rp-msg');
    const empty  = $('#rp-empty');
    const savedLabel  = picker.dataset.savedLabel || 'Saved remarks';
    const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    let target = null;          // { row, ta, trigger }
    let returnFocus = null;
    let activeGroup = 'all';

    function makeItem(text) {
      const li  = document.createElement('li');
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'rp-item';
      btn.dataset.text = text;
      const t = document.createElement('span'); t.className = 'rp-item-text'; t.textContent = text;
      const c = document.createElement('span'); c.className = 'rp-item-current'; c.textContent = 'Current';
      const g = document.createElement('span'); g.className = 'rp-item-go';
      g.innerHTML = $('.rp-item-go', list).innerHTML;   // reuse the static chevron icon
      btn.append(t, c, g);
      li.append(btn);
      return li;
    }

    function addSavedRemark(text) {
      let section = $('.rp-group[data-group="saved"]', list);
      if (!section) {
        section = document.createElement('section');
        section.className = 'rp-group';
        section.dataset.group = 'saved';
        section.setAttribute('aria-labelledby', 'rp-g-saved');
        const h3 = document.createElement('h3');
        h3.className = 'rp-group-title';
        h3.id = 'rp-g-saved';
        const dot = document.createElement('span'); dot.className = 'rp-dot'; dot.dataset.tone = 'saved';
        h3.append(dot, savedLabel);
        const ul = document.createElement('ul'); ul.className = 'rp-items';
        section.append(h3, ul);
        list.insertBefore(section, empty);

        const chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'rp-chip';
        chip.dataset.group = 'saved';
        chip.setAttribute('aria-pressed', 'false');
        chip.append(dot.cloneNode(), savedLabel);
        $('.rp-chips', picker).append(chip);
      }
      $('.rp-items', section).append(makeItem(text));
    }

    function visibleItems() {
      return $$('.rp-item', list).filter(b => !b.closest('li').hidden && !b.closest('.rp-group').hidden);
    }

    function applyFilter() {
      const q = norm(search.value);
      const words = q ? q.split(' ') : [];
      const group = words.length ? 'all' : activeGroup;   // searching looks across every group
      $$('.rp-chip', picker).forEach(c => c.setAttribute('aria-pressed', String(c.dataset.group === group)));

      let shown = 0;
      $$('.rp-group', list).forEach(section => {
        const inGroup = group === 'all' || section.dataset.group === group;
        let count = 0;
        $$('.rp-item', section).forEach(btn => {
          const text = norm(btn.dataset.text);
          const show = inGroup && words.every(w => text.includes(w));
          btn.closest('li').hidden = !show;
          if (show) count++;
        });
        section.hidden = count === 0;
        shown += count;
      });
      empty.hidden = shown > 0;
      $('#rp-empty-q').textContent = search.value.trim();
    }

    function openPicker(trigger) {
      const row = trigger.closest('.manage-row');
      const ta  = $('[data-remark]', row);
      target = { row, ta, trigger };
      returnFocus = trigger;

      const current = ta.value.trim();
      $('#rp-student').textContent = row.dataset.studentName;
      $('#rp-current').hidden = !current;
      $('#rp-current-text').textContent = current;
      $('input[name="rp-mode"][value="replace"]', picker).checked = true;
      msg.hidden = true;

      $$('.rp-item', list).forEach(btn => {
        const isCurrent = current !== '' && norm(btn.dataset.text) === norm(current);
        btn.classList.toggle('is-current', isCurrent);
        if (isCurrent) btn.setAttribute('aria-current', 'true'); else btn.removeAttribute('aria-current');
      });

      search.value = '';
      activeGroup = 'all';
      applyFilter();
      list.scrollTop = 0;
      $('.rp-chips', picker).scrollLeft = 0;

      picker.style.display = 'flex';
      void picker.offsetHeight;                  // let the open transition run
      picker.classList.add('open');
      document.body.style.overflow = 'hidden';
      // Desktop: start in search. Phones: don't pop the keyboard over the list.
      setTimeout(() => (finePointer ? search : $('#rp-title')).focus(), 60);
    }

    function closePicker() { closeModal(picker); }

    // However the picker closes (button, Esc, backdrop), put focus back sensibly
    new MutationObserver(() => {
      if (!picker.classList.contains('open') && target) {
        const el = returnFocus;
        target = null;
        returnFocus = null;
        if (el) setTimeout(() => el.focus(), 0);
      }
    }).observe(picker, { attributes: true, attributeFilter: ['class'] });

    function combine(current, addition) {
      current = current.trim();
      if (!current) return addition;
      if (norm(current).includes(norm(addition))) return current;
      return (/[.!?]$/.test(current) ? current : current + '.') + ' ' + addition;
    }

    function choose(text) {
      if (!target) return;
      const { ta, trigger } = target;
      const mode = $('input[name="rp-mode"]:checked', picker).value;
      const next = mode === 'append' ? combine(ta.value, text) : text;

      if (next.length > CFG.maxLen) {
        msg.textContent = 'That would make the remark longer than ' + CFG.maxLen +
          ' characters. Choose “Replace it”, or shorten the current remark first.';
        msg.hidden = false;
        return;
      }

      ta.value = next;
      grow(ta);
      refreshRemarkUi(ta);
      setStatus(ta, null);
      returnFocus = trigger;
      closePicker();
      flash(ta);
      saveField(ta);
    }

    list.addEventListener('click', e => {
      const item = e.target.closest('.rp-item');
      if (item) choose(item.dataset.text);
    });

    $('.rp-chips', picker).addEventListener('click', e => {
      const chip = e.target.closest('.rp-chip');
      if (!chip) return;
      activeGroup = chip.dataset.group;
      search.value = '';
      applyFilter();
      list.scrollTop = 0;
      chip.scrollIntoView({ block: 'nearest', inline: 'nearest' });   // keep the chosen chip in view on phones
    });

    search.addEventListener('input', applyFilter);

    $('[data-rp-close]', picker).addEventListener('click', closePicker);

    $('[data-rp-own]', picker).addEventListener('click', () => {
      if (!target) return;
      const ta = target.ta;
      returnFocus = ta;
      closePicker();
      setTimeout(() => { ta.setSelectionRange(ta.value.length, ta.value.length); }, 10);
    });

    // Keyboard: ↓/↑ moves through results, Tab stays inside the dialog
    picker.addEventListener('keydown', e => {
      const items = visibleItems();
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || (e.key === 'Enter' && e.target === search)) {
        const i = items.indexOf(document.activeElement);
        if (e.target === search && (e.key === 'ArrowDown' || e.key === 'Enter')) {
          if (items[0]) { e.preventDefault(); items[0].focus(); }
          return;
        }
        if (i === -1) return;
        e.preventDefault();
        if (e.key === 'ArrowDown') (items[i + 1] || items[i]).focus();
        else if (i === 0) search.focus();
        else items[i - 1].focus();
        return;
      }
      if (e.key === 'Tab') {
        const focusables = $$('button, input, [tabindex="0"]', picker)
          .filter(el => !el.disabled && el.offsetParent !== null && !(el.type === 'radio' && !el.checked));
        const first = focusables[0];
        const last  = focusables[focusables.length - 1];
        if (e.shiftKey && (document.activeElement === first || document.activeElement === $('#rp-title'))) {
          e.preventDefault(); last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault(); first.focus();
        }
      }
    });
  },
};
