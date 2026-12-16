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
  initSwipe();
  initMore();
  initPolling();
  if (document.querySelector('[data-start-selecting]')) setSelecting(true);
}

function field(name) {
  return bulk.querySelector(`input[name="${name}"]`)?.value ?? '';
}

function showToast(text, actionLabel, onAction) {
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
  } else {
    setTimeout(() => toast.remove(), 4000);
  }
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
  }
  updateCount();
}

function updateCount() {
  const boxes = [...document.querySelectorAll('[data-select]')];
  for (const box of boxes) box.closest('.mail-item')?.classList.toggle('is-selected', box.checked);
  const count = boxes.filter((box) => box.checked).length;
  const label = bulk.querySelector('[data-bulk-count]');
  if (label && count > 0) label.textContent = label.dataset.template.replace('{count}', String(count));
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
    if (chosen === 0 || (button?.value === 'move' && !bulk.elements.target.value)) {
      event.preventDefault();
      return;
    }
    if (button?.dataset.confirm) {
      if (!window.confirm(button.dataset.confirm)) {
        event.preventDefault();
        return;
      }
      bulk.querySelector('[data-confirm-field]').value = '1';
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
    drag = { row, item, x: event.clientX, y: event.clientY, dx: 0, active: false };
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
      if (await post('delete', [uid], confirmField ? { confirm: '1' } : {})) removeItem(item);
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
