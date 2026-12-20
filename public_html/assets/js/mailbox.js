// Message list behaviour (SPEC §8.2): selection, swipe gestures, infinite scroll
// and the 60-second new-mail check. Without JavaScript the list still works
// through plain links and forms.

const region = document.querySelector('[data-mail-region]');
const bulk = document.querySelector('[data-bulk]');
const POLL_MS = 60_000;
const LONG_PRESS_MS = 500;
const SWIPE_SHARE = 0.35;
let observer = null; // infinite scroll; declared before init runs

if (region && bulk) {
  initSelection();
  initSelectAll();
  initSwipe();
  initMore();
  initPolling();
  if (document.querySelector('[data-start-selecting]')) setSelecting(true);
}

function field(name) {
  return bulk.querySelector(`input[name="${name}"]`)?.value ?? '';
}

function showToast(text, actionLabel, onAction, ms) {
  document.querySelector('.toast--fixed')?.remove();
  const toast = document.createElement('p');
  toast.className = 'toast toast--fixed';
  toast.setAttribute('role', 'status');
  const span = document.createElement('span');
  span.textContent = text;
  toast.append(span);
  if (actionLabel) {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = actionLabel;
    button.addEventListener('click', () => { toast.remove(); onAction(); });
    toast.append(button);
  }
  if (!actionLabel || ms) setTimeout(() => toast.remove(), ms ?? 4000);
  document.body.append(toast);
}

async function post(action, uids, extra = {}) {
  const body = new FormData();
  body.set('_csrf', field('_csrf'));
  body.set('folder', field('folder'));
  body.set('action', action);
  for (const uid of uids) body.append('uids[]', uid);
  for (const [key, value] of Object.entries(extra)) body.set(key, value);
  try {
    const response = await fetch('/mail/action', {
      method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' },
    });
    if (response.status === 401) { location.href = '/login'; return false; }
    if (!response.ok) throw new Error(String(response.status));
    return true;
  } catch {
    showToast(region.dataset.msgError);
    return false;
  }
}

// ---------- Selection ----------
function selecting() {
  return document.body.classList.contains('is-selecting');
}

function setSelecting(on) {
  document.body.classList.toggle('is-selecting', on);
  if (!on) {
    for (const box of document.querySelectorAll('[data-select]')) box.checked = false;
    const scope = bulk.querySelector('[data-scope-field]');
    if (scope) scope.value = '';
  }
  updateCount();
}

function updateCount() {
  const boxes = [...document.querySelectorAll('[data-select]')];
  for (const box of boxes) box.closest('.mail-item')?.classList.toggle('is-selected', box.checked);
  const count = boxes.filter((box) => box.checked).length;
  const label = bulk.querySelector('[data-bulk-count]');
  const all = bulk.querySelector('[data-select-all]');
  if (all) all.checked = boxes.length > 0 && count === boxes.length;
  const banner = bulk.querySelector('[data-scope-banner]');
  const scope = bulk.querySelector('[data-scope-field]');
  if (scope && count < boxes.length) scope.value = '';
  if (banner) banner.hidden = !(all?.checked && scope?.value !== 'all' && Number(banner.dataset.total) > boxes.length);
  if (label && scope?.value === 'all') {
    label.textContent = label.dataset.templateAll.replace('{count}', banner?.dataset.total ?? String(count));
  } else if (label && count > 0) {
    label.textContent = label.dataset.template.replace('{count}', String(count));
  }
}

function initSelectAll() {
  const all = bulk.querySelector('[data-select-all]');
  all?.addEventListener('change', () => {
    for (const box of document.querySelectorAll('[data-select]')) box.checked = all.checked;
    const scope = bulk.querySelector('[data-scope-field]');
    if (scope) scope.value = '';
    updateCount();
  });
  bulk.querySelector('[data-scope-all]')?.addEventListener('click', () => {
    bulk.querySelector('[data-scope-field]').value = 'all';
    updateCount();
  });
}

function initSelection() {
  region.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-select-toggle]');
    if (toggle) {
      event.preventDefault();
      setSelecting(!selecting());
      return;
    }
    const row = event.target.closest('.mail-row');
    if (row && (selecting() || row.dataset.suppressClick)) {
      event.preventDefault();
      delete row.dataset.suppressClick;
      if (selecting()) {
        const box = row.closest('.mail-item').querySelector('[data-select]');
        box.checked = !box.checked;
        updateCount();
      }
    }
  });
  region.addEventListener('change', (event) => {
    if (event.target.matches('[data-select]')) updateCount();
  });
  bulk.querySelector('[data-bulk-cancel]')?.addEventListener('click', (event) => {
    event.preventDefault();
    setSelecting(false);
  });
  bulk.addEventListener('submit', (event) => {
    const button = event.submitter;
    const chosen = document.querySelectorAll('[data-select]:checked').length;
    const everything = bulk.querySelector('[data-scope-field]')?.value === 'all';
    if ((chosen === 0 && !everything) || (button?.value === 'move' && !bulk.elements.target.value)) {
      event.preventDefault();
      return;
    }
    if (button?.dataset.confirm) {
      if (!window.confirm(button.dataset.confirm)) {
        event.preventDefault();
        return;
      }
      bulk.querySelector('[data-confirm-field]').value = '1';
    } else if (button?.dataset.undoable !== undefined && window.fetch) {
      event.preventDefault();
      deferBulk(button.value);
    }
  });
}

// ---------- Swipe: left = delete, right = read / unread; long press = select ----------
function initSwipe() {
  let drag = null;

  region.addEventListener('pointerdown', (event) => {
    const row = event.target.closest('.mail-row');
    if (!row || event.pointerType === 'mouse' || selecting()) return;
    const item = row.closest('.mail-item');
    const swipeable = item.hasAttribute('data-uid');
    drag = { row, item, x: event.clientX, y: event.clientY, dx: 0, active: false, swipeable };
    drag.timer = setTimeout(() => {
      if (!drag || drag.active) return;
      row.dataset.suppressClick = '1';
      setSelecting(true);
      item.querySelector('[data-select]').checked = true;
      updateCount();
      drag = null;
    }, LONG_PRESS_MS);
  });

  region.addEventListener('pointermove', (event) => {
    if (!drag) return;
    const dx = event.clientX - drag.x;
    const dy = event.clientY - drag.y;
    if (!drag.active) {
      if (Math.abs(dy) > 10) { clearTimeout(drag.timer); drag = null; return; }
      if (Math.abs(dx) < 10) return;
      if (!drag.swipeable) { clearTimeout(drag.timer); drag = null; return; }
      clearTimeout(drag.timer);
      drag.active = true;
      drag.item.classList.add('is-dragging');
    }
    drag.dx = dx;
    drag.item.classList.toggle('is-swiping-right', dx > 0);
    drag.row.style.transform = `translateX(${dx}px)`;
  });

  const finish = async () => {
    if (!drag) return;
    clearTimeout(drag.timer);
    const { row, item, dx, active } = drag;
    drag = null;
    if (!active) return;
    row.dataset.suppressClick = '1';
    setTimeout(() => delete row.dataset.suppressClick, 400);
    item.classList.remove('is-dragging');
    const limit = row.offsetWidth * SWIPE_SHARE;
    row.style.transform = '';
    const uid = item.dataset.uid;
    if (dx < -limit) {
      const confirmField = bulk.querySelector('[data-confirm-field]');
      const purgeButton = bulk.querySelector('button[value="delete"][data-confirm]');
      if (confirmField && purgeButton && !window.confirm(purgeButton.dataset.confirm)) return;
      if (confirmField) {
        if (await post('delete', [uid], { confirm: '1' })) removeItem(item);
      } else {
        deferAction('delete', [item], formData('delete', [uid]), 1);
      }
    } else if (dx > limit) {
      const unread = item.classList.contains('is-unread');
      if (await post(unread ? 'read' : 'unread', [uid])) item.classList.toggle('is-unread', !unread);
    }
  };
  region.addEventListener('pointerup', finish);
  region.addEventListener('pointercancel', finish);
}

function removeItem(item) {
  item.style.maxHeight = `${item.offsetHeight}px`;
  requestAnimationFrame(() => {
    item.classList.add('is-leaving');
    setTimeout(() => {
      const group = item.closest('.mail-group');
      item.remove();
      if (group && !group.querySelector('.mail-item')) group.remove();
    }, 300);
  });
}

// ---------- Undo: delete, move and spam wait a few seconds (SPEC §9A) ----------
const UNDO_MS = 6000;
let pending = null;

function formData(action, uids, extra = {}) {
  const body = new FormData();
  body.set('_csrf', field('_csrf'));
  body.set('folder', field('folder'));
  body.set('action', action);
  for (const uid of uids) body.append('uids[]', uid);
  for (const [key, value] of Object.entries(extra)) body.set(key, value);
  return body;
}

function deferBulk(action) {
  const everything = bulk.querySelector('[data-scope-field]')?.value === 'all';
  const items = [...document.querySelectorAll('[data-select]:checked')].map((box) => box.closest('.mail-item'));
  const body = new FormData(bulk);
  body.set('action', action);
  const count = everything ? Number(bulk.querySelector('[data-scope-banner]')?.dataset.total ?? items.length) : items.length;
  setSelecting(false);
  deferAction(action, items, body, count);
}

function deferAction(action, items, body, count) {
  commitPending();
  for (const item of items) item.classList.add('is-pending');
  const message = (bulk.dataset['msg' + action.charAt(0).toUpperCase() + action.slice(1)] ?? '').replace('{count}', String(count));
  const entry = { items, body, timer: null };
  entry.timer = setTimeout(() => commitPending(), UNDO_MS);
  pending = entry;
  showToast(message, bulk.dataset.msgUndo, () => {
    clearTimeout(entry.timer);
    pending = null;
    for (const item of items) item.classList.remove('is-pending');
  }, UNDO_MS);
}

async function commitPending(keepalive = false) {
  const entry = pending;
  if (!entry) return;
  pending = null;
  clearTimeout(entry.timer);
  document.querySelector('.toast--fixed')?.remove();
  try {
    const response = await fetch('/mail/action', {
      method: 'POST', body: entry.body, credentials: 'same-origin', keepalive, headers: { Accept: 'application/json' },
    });
    if (response.status === 401) { location.href = '/login'; return; }
    if (!response.ok) throw new Error(String(response.status));
    for (const item of entry.items) {
      const group = item.closest('.mail-group');
      item.remove();
      if (group && !group.querySelector('.mail-item')) group.remove();
    }
  } catch {
    for (const item of entry.items) item.classList.remove('is-pending');
    showToast(region.dataset.msgError);
  }
}

addEventListener('pagehide', () => { commitPending(true); });
document.addEventListener('visibilitychange', () => { if (document.hidden) commitPending(true); });

// ---------- Infinite scroll ----------

function initMore() {
  if (!('IntersectionObserver' in window)) return;
  observer = new IntersectionObserver((entries) => {
    for (const entry of entries) if (entry.isIntersecting) loadMore(entry.target);
  }, { rootMargin: '400px' });
  observeMore();
}

function observeMore() {
  const more = region.querySelector('[data-more]');
  if (more && observer) observer.observe(more);
}

async function loadMore(link) {
  if (link.dataset.loading) return;
  link.dataset.loading = '1';
  observer.unobserve(link);
  const url = new URL(link.href, location.href);
  url.searchParams.set('partial', 'rows');
  try {
    const response = await fetch(url, { credentials: 'same-origin' });
    if (!response.ok) throw new Error(String(response.status));
    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    const container = region.querySelector('[data-groups]');
    for (const section of doc.querySelectorAll('[data-group]')) {
      const last = container.querySelector('[data-group]:last-of-type');
      if (last && last.dataset.group === section.dataset.group) {
        last.querySelector('.mail-rows').append(...section.querySelectorAll('.mail-item'));
      } else {
        container.append(section);
      }
    }
    link.remove();
    const next = doc.querySelector('[data-more]');
    if (next) { container.append(next); observeMore(); }
  } catch {
    delete link.dataset.loading; // the plain link still works
  }
}

// ---------- New mail check every 60 seconds ----------
function initPolling() {
  setInterval(checkNew, POLL_MS);
}

async function checkNew() {
  const list = region.querySelector('[data-mail-list]');
  if (!list || document.hidden) return;
  try {
    const response = await fetch(list.dataset.statusUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (response.status === 401) { location.href = '/login'; return; }
    if (!response.ok) return;
    const status = await response.json();
    const chip = region.querySelector('[data-checked]');
    if (chip) chip.textContent = region.dataset.msgChecked.replace('{time}', status.checked);
    if (String(status.uidnext) === list.dataset.uidnext && String(status.unread) === list.dataset.unread) return;
    if (!selecting() && window.scrollY + (document.getElementById('main')?.scrollTop ?? 0) < 300) {
      await reloadRegion();
    } else {
      showToast(region.dataset.msgNew, region.dataset.msgShow, () => { scrollTo({ top: 0 }); document.getElementById('main')?.scrollTo({ top: 0 }); reloadRegion(); });
    }
  } catch {
    // Offline for a moment; the next check tries again.
  }
}

async function reloadRegion() {
  const url = new URL(location.href);
  url.searchParams.delete('page');
  url.searchParams.delete('select');
  url.searchParams.set('partial', 'region');
  const response = await fetch(url, { credentials: 'same-origin' });
  if (!response.ok) return;
  region.innerHTML = await response.text();
  setSelecting(false);
  observeMore();
}
