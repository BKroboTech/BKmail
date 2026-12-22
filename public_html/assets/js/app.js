// Shared page behaviour. Everything works without JavaScript; this only refines it.

// Theme button: switch to the opposite of what is shown now, also when the theme
// follows the system setting.
for (const form of document.querySelectorAll('[data-theme-toggle]')) {
  form.addEventListener('submit', (event) => {
    const button = event.submitter ?? form.querySelector('button[name="theme"]');
    if (!button) return;
    const forced = document.documentElement.dataset.theme;
    const dark = forced ? forced === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
    button.value = dark ? 'light' : 'dark';
  });
}

// Top bar (SPEC 9H): the language list submits on change; a theme button applies the theme
// in place and saves it in the background. Without JavaScript both forms post normally.
document.querySelector('select[data-autosubmit]')?.addEventListener('change', (event) => {
  event.target.form.submit();
});
const themeSwitch = document.querySelector('form[data-theme-switch]');
themeSwitch?.addEventListener('click', (event) => {
  const button = event.target.closest('button[name="theme"]');
  if (!button) return;
  event.preventDefault();
  const theme = button.value;
  if (theme === 'auto') delete document.documentElement.dataset.theme;
  else document.documentElement.dataset.theme = theme;
  for (const other of themeSwitch.querySelectorAll('button[name="theme"]')) {
    other.setAttribute('aria-pressed', String(other === button));
  }
  // The browser chrome colour follows the page right away.
  const paper = getComputedStyle(document.body).backgroundColor;
  for (const meta of document.querySelectorAll('meta[name="theme-color"]')) meta.content = paper;
  const data = new FormData(themeSwitch);
  data.set('theme', theme);
  fetch(themeSwitch.action, { method: 'POST', body: data, redirect: 'manual', credentials: 'same-origin' }).catch(() => {});
});

// Forms that ask before they do something that cannot be undone (data-confirm-form="question").
document.addEventListener('submit', (event) => {
  const text = event.target?.dataset?.confirmForm;
  if (text && !window.confirm(text)) event.preventDefault();
});

// Service worker: static files and the offline page only (SPEC §8.7). The version
// comes from this module's own URL, so a release replaces the cache.
if ('serviceWorker' in navigator) {
  const version = new URL(import.meta.url).searchParams.get('v') ?? '0';
  navigator.serviceWorker.register('/sw.js?v=' + encodeURIComponent(version)).catch(() => {});
}
