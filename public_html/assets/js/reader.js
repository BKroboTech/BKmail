// Reading screen (SPEC §8.3): the mail frame grows to its content, the print
// button, the purge confirmation and closing the "more" menu. Without JavaScript
// the frame scrolls on its own and everything else is plain links and forms.

const frame = document.querySelector('[data-mail-frame]');

if (frame) {
  // The frame is same-origin without scripts (sandbox), so its height can be read here.
  const fit = () => {
    const doc = frame.contentDocument;
    if (!doc?.documentElement) return;
    frame.style.height = `${Math.max(doc.documentElement.scrollHeight, doc.body?.scrollHeight ?? 0) + 2}px`;
  };
  frame.addEventListener('load', () => {
    fit();
    const doc = frame.contentDocument;
    if (doc?.body && 'ResizeObserver' in window) new ResizeObserver(fit).observe(doc.body);
    for (const img of doc?.images ?? []) img.addEventListener('load', fit);
  });
  if (frame.contentDocument?.readyState === 'complete') fit();
}

for (const button of document.querySelectorAll('[data-print]')) {
  button.hidden = false;
  button.addEventListener('click', () => {
    button.closest('details')?.removeAttribute('open');
    window.print();
  });
}

for (const form of document.querySelectorAll('.reader-bar form')) {
  const field = form.querySelector('[data-confirm-field]');
  const button = form.querySelector('[data-confirm]');
  if (!field || !button) continue;
  form.addEventListener('submit', (event) => {
    if (!window.confirm(button.dataset.confirm)) {
      event.preventDefault();
      return;
    }
    field.value = '1';
  });
}

const menu = document.querySelector('.reader-bar .menu');
if (menu) {
  document.addEventListener('click', (event) => {
    if (menu.open && !menu.contains(event.target)) menu.open = false;
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && menu.open) {
      menu.open = false;
      menu.querySelector('summary')?.focus();
    }
  });
}
