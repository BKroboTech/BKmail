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
