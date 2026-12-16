// Reading screen (SPEC \u00a78.3): the mail frame grows to its content, the print
// button, the purge confirmation and closing the "more" menu. Runs for the reading
// page and again for every message loaded into the desktop reading pane. Without
// JavaScript the frame scrolls on its own and everything else is plain links and forms.

function initReader(root) {
  const frame = root.querySelector('[data-mail-frame]');
  if (frame) {
    // The frame is same-origin without scripts (sandbox), so its height can be read here.
    const fit = () => {
      const doc = frame.contentDocument;
      if (!doc?.documentElement) return;
      frame.style.height = `${Math.max(doc.documentElement.scrollHeight, doc.body?.scrollHeight ?? 0) + 2}px`;
    };
    const ready = () => {
      fit();
      const doc = frame.contentDocument;
      if (!doc?.body) return;
      if ('ResizeObserver' in window) new ResizeObserver(fit).observe(doc.body);
      for (const img of doc.images) img.addEventListener('load', fit);
      document.dispatchEvent(new CustomEvent('mailframe', { detail: doc }));
    };
    frame.addEventListener('load', ready);
    if (frame.contentDocument?.readyState === 'complete' && frame.contentDocument.URL !== 'about:blank') ready();
  }

  for (const button of root.querySelectorAll('[data-print]')) {
    button.hidden = false;
    button.addEventListener('click', () => {
      button.closest('details')?.removeAttribute('open');
      window.print();
    });
  }

  for (const form of root.querySelectorAll('.reader-bar form')) {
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
}

if (document.body.classList.contains('page--reader')) initReader(document);
document.addEventListener('readerload', (event) => initReader(event.detail));

const openMenu = () => document.querySelector('.reader-bar .menu[open]');
document.addEventListener('click', (event) => {
  const menu = openMenu();
  if (menu && !menu.contains(event.target)) menu.open = false;
});
document.addEventListener('keydown', (event) => {
  const menu = openMenu();
  if (event.key === 'Escape' && menu) {
    menu.open = false;
    menu.querySelector('summary')?.focus();
  }
});
