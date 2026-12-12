// Sign-in page: show/hide password, lockout countdown, busy state (SPEC §8.1).

const form = document.querySelector('[data-login-form]');
const submit = document.querySelector('[data-login-submit]');

const toggle = document.querySelector('[data-password-toggle]');
if (toggle) {
  const input = document.getElementById(toggle.getAttribute('aria-controls'));
  toggle.hidden = false;
  toggle.addEventListener('click', () => {
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(show));
    toggle.setAttribute('aria-label', show ? toggle.dataset.labelHide : toggle.dataset.labelShow);
    input.focus();
  });
}

const countdown = document.querySelector('[data-countdown]');
if (countdown) {
  const end = Date.now() + Number.parseInt(countdown.dataset.countdown, 10) * 1000;
  const tick = () => {
    const left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
    countdown.textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
    if (left === 0) {
      countdown.closest('[data-lock]')?.remove();
      if (submit) submit.disabled = false;
      return;
    }
    window.setTimeout(tick, 1000);
  };
  tick();
}

if (form && submit) {
  form.addEventListener('submit', () => {
    // Disable after the browser has collected the form data.
    window.setTimeout(() => {
      submit.disabled = true;
      const label = submit.querySelector('[data-label]');
      if (label) label.textContent = submit.dataset.busy;
    }, 0);
  });
}
