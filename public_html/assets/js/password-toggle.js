// Show/hide password buttons: any [data-password-toggle] controls the input named by aria-controls.

for (const toggle of document.querySelectorAll('[data-password-toggle]')) {
  const input = document.getElementById(toggle.getAttribute('aria-controls'));
  if (!input) continue;
  toggle.hidden = false;
  toggle.addEventListener('click', () => {
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(show));
    toggle.setAttribute('aria-label', show ? toggle.dataset.labelHide : toggle.dataset.labelShow);
    input.focus();
  });
}
