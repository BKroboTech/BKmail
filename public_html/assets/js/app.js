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
