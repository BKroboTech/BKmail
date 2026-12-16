// Wide screens (SPEC \u00a78.2): folder column with counts, the reading pane next to the
// list and resizable columns. Without JavaScript rows open the reading page.


const wide = window.matchMedia('(min-width: 1024px)');
const body = document.body;
const sidebar = document.querySelector('[data-sidebar]');
const pane = document.querySelector('[data-reading-pane]');
const emptyPane = pane ? pane.innerHTML : '';

// ---------- Folder column ----------
let sidebarLoaded = false;

function markCurrent() {
  const params = new URLSearchParams(location.search);
  const folder = params.get('folder');
  for (const link of sidebar.querySelectorAll('.sidebar__link')) {
    const url = new URL(link.href);
    const current = url.pathname === location.pathname
      && (url.pathname !== '/' || url.searchParams.get('folder') === folder);
    if (current) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  }
}

async function loadSidebar() {
  if (!sidebar || sidebarLoaded || !wide.matches) return;
  sidebarLoaded = true;
  try {
    const response = await fetch('/mail/sidebar', { credentials: 'same-origin' });
    if (!response.ok || response.redirected) return;
    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    const folders = doc.querySelector('[data-folders]');
    if (!folders) return;
    sidebar.querySelector('[data-folders]').replaceWith(folders);
    sidebar.querySelector('[data-quota-slot]').textContent = doc.querySelector('[data-quota]')?.textContent ?? '';
    markCurrent();
  } catch {
    // The fixed links stay.
  }
}

if (sidebar) {
  markCurrent();
  loadSidebar();
  wide.addEventListener('change', loadSidebar);
}

// ---------- Reading pane ----------
let request = 0;

function messagePath(href) {
  const url = new URL(href, location.href);
  return url.origin === location.origin && url.pathname === '/message' ? url.pathname + url.search : null;
}

function fromHash() {
  const value = new URLSearchParams(location.hash.slice(1)).get('open');
  return value ? messagePath(value) : null;
}

function markOpen(path) {
  for (const row of document.querySelectorAll('.mail-row')) {
    const open = path !== null && messagePath(row.href) === path;
    row.closest('.mail-item')?.classList.toggle('is-open', open);
    if (open) row.setAttribute('aria-current', 'true');
    else row.removeAttribute('aria-current');
  }
}

async function open(path) {
  const id = ++request;
  markOpen(path);
  pane.setAttribute('aria-busy', 'true');
  const url = new URL(path, location.href);
  url.searchParams.set('partial', 'pane');
  try {
    const response = await fetch(url, { credentials: 'same-origin' });
    if (id !== request) return;
    if (response.redirected || !response.ok) {
      // A draft, a lost session or a missing message: let the full page handle it.
      history.replaceState(null, '', location.pathname + location.search);
      location.href = path;
      return;
    }
    pane.innerHTML = await response.text();
    pane.scrollTop = 0;
    // Actions come back to this list; the star keeps the message open.
    const here = location.pathname + location.search;
    for (const input of pane.querySelectorAll('input[name="back"]')) {
      input.value = messagePath(input.value) ? here + location.hash : here;
    }
    document.dispatchEvent(new CustomEvent('readerload', { detail: pane }));
    for (const row of document.querySelectorAll('.mail-item.is-open.is-unread')) row.classList.remove('is-unread');
  } catch {
    if (id === request) location.href = path;
  } finally {
    if (id === request) pane.removeAttribute('aria-busy');
  }
}

function sync() {
  const path = fromHash();
  if (path && wide.matches) {
    open(path);
  } else {
    request++;
    markOpen(null);
    pane.innerHTML = emptyPane;
  }
}

if (pane) {
  document.addEventListener('click', (event) => {
    const row = event.target.closest('.mail-row');
    if (!row || !wide.matches || event.defaultPrevented || event.button !== 0) return;
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const path = messagePath(row.href);
    if (!path) return;
    event.preventDefault();
    const hash = '#' + new URLSearchParams({ open: path });
    if (location.hash === hash) open(path);
    else location.hash = hash;
  });
  addEventListener('hashchange', sync);
  if (fromHash()) sync();
}

// ---------- Resizable columns ----------
const limits = { side: [200, 360], list: [280, 640] };

function setWidth(name, value) {
  const [min, max] = limits[name];
  const width = Math.round(Math.min(max, Math.max(min, value)));
  body.style.setProperty(`--pane-${name}`, `${width}px`);
  const handle = document.querySelector(`[data-resize="${name}"]`);
  handle.setAttribute('aria-valuenow', String(width));
  return width;
}

function store(name, width) {
  try { localStorage.setItem(`bkmail.pane.${name}`, String(width)); } catch { /* private mode */ }
}

for (const handle of document.querySelectorAll('[data-resize]')) {
  const name = handle.dataset.resize;
  const column = () => (name === 'side' ? sidebar : document.getElementById('main'));
  handle.hidden = false;
  handle.tabIndex = 0;
  handle.setAttribute('aria-valuemin', String(limits[name][0]));
  handle.setAttribute('aria-valuemax', String(limits[name][1]));
  let saved = null;
  try { saved = Number(localStorage.getItem(`bkmail.pane.${name}`)); } catch { /* private mode */ }
  if (saved) setWidth(name, saved);

  handle.addEventListener('pointerdown', (event) => {
    event.preventDefault();
    handle.setPointerCapture(event.pointerId);
    handle.classList.add('is-dragging');
    const startX = event.clientX;
    const startWidth = column().getBoundingClientRect().width;
    let width = startWidth;
    const move = (e) => { width = setWidth(name, startWidth + e.clientX - startX); };
    const end = () => {
      handle.classList.remove('is-dragging');
      handle.removeEventListener('pointermove', move);
      store(name, width);
    };
    handle.addEventListener('pointermove', move);
    handle.addEventListener('lostpointercapture', end, { once: true });
  });
  handle.addEventListener('keydown', (event) => {
    const step = { ArrowLeft: -20, ArrowRight: 20 }[event.key];
    if (!step) return;
    event.preventDefault();
    store(name, setWidth(name, column().getBoundingClientRect().width + step));
  });
}
