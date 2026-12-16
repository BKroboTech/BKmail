// Keyboard shortcuts (SPEC \u00a78.8).

const dialog = document.querySelector('[data-shortcuts]');

// Single-key shortcuts can be turned off (WCAG 2.1.4); remembered in this browser.
const OFF = 'bkm.keys.off';
let enabled = true;
try { enabled = localStorage.getItem(OFF) !== '1'; } catch { /* storage blocked */ }
const toggle = dialog?.querySelector('[data-shortcuts-enabled]');
if (toggle) {
  toggle.checked = enabled;
  toggle.addEventListener('change', () => {
    enabled = toggle.checked;
    try {
      if (enabled) localStorage.removeItem(OFF); else localStorage.setItem(OFF, '1');
    } catch { /* storage blocked */ }
  });
}
for (const button of document.querySelectorAll('[data-shortcuts-open]')) {
  button.hidden = false;
  button.addEventListener('click', () => dialog?.showModal());
}

function reader() {
  const pane = document.querySelector('[data-reading-pane]');
  if (pane?.querySelector('.reader-bar')) return pane;
  return document.body.classList.contains('page--reader') ? document : null;
}

function step(direction) {
  const rows = [...document.querySelectorAll('.mail-row')];
  if (rows.length === 0) return;
  const open = rows.findIndex((row) => row.closest('.mail-item')?.classList.contains('is-open'));
  const current = open >= 0 ? open : rows.indexOf(document.activeElement);
  const next = rows[Math.min(rows.length - 1, Math.max(0, current < 0 ? 0 : current + direction))];
  next.focus();
  next.scrollIntoView({ block: 'nearest' });
  if (open >= 0) next.click();
}

function handle(event) {
  if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey || event.repeat) return;
  if (!enabled || dialog?.open) return;
  const target = event.target;
  if (target.closest?.('input, textarea, select, [contenteditable=""], [contenteditable="true"]')) return;
  const inReader = (selector) => reader()?.querySelector(selector);
  let done = true;
  switch (event.key) {
    case 'c': location.href = '/compose'; break;
    case 'r': case 'a': case 'f': {
      const link = inReader(`[data-key="${event.key}"]`);
      if (link) link.click(); else done = false;
      break;
    }
    case 'e': case 'Delete': {
      const button = inReader('.reader-bar__delete');
      if (button) button.click(); else done = false;
      break;
    }
    case 'j': step(1); break;
    case 'k': step(-1); break;
    case '/': {
      const field = document.querySelector('.search-field input');
      if (field) { field.focus(); field.select(); } else location.href = '/search';
      break;
    }
    case '?': dialog?.showModal(); break;
    default: done = false;
  }
  if (done) event.preventDefault();
}

document.addEventListener('keydown', handle);
// Also while the focus is inside a mail body (same-origin frame without scripts).
document.addEventListener('mailframe', (event) => event.detail.addEventListener('keydown', handle));
for (const frame of document.querySelectorAll('[data-mail-frame]')) {
  frame.contentDocument?.addEventListener('keydown', handle);
}
