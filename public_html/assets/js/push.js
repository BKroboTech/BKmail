// Notifications on this device (SPEC §9B): ask the browser for permission, subscribe to
// Web Push and hand the subscription to the server. Without this script the page still
// shows the settings; the button just does nothing.

const root = document.querySelector('[data-push]');
if (root) init();

function init() {
  const state = root.querySelector('[data-push-state]');
  const button = root.querySelector('[data-push-enable]');
  const form = root.querySelector('[data-push-form]');
  const field = root.querySelector('[data-push-field]');

  const say = (key) => {
    state.hidden = false;
    state.textContent = root.dataset[key];
  };

  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    button.disabled = true;
    say('msgUnsupported');
    return;
  }
  if (Notification.permission === 'denied') say('msgDenied');

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    button.disabled = true;
    try {
      const permission = await Notification.requestPermission();
      if (permission !== 'granted') {
        say('msgDenied');
        return;
      }
      const registration = await navigator.serviceWorker.ready;
      const existing = await registration.pushManager.getSubscription();
      const subscription = existing ?? await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: base64ToBytes(root.dataset.key),
      });
      field.value = JSON.stringify(subscription.toJSON());
      const response = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!response.ok) throw new Error(String(response.status));
      say('msgDone');
      setTimeout(() => location.reload(), 800);
    } catch {
      say('msgError');
    } finally {
      button.disabled = false;
    }
  });
}

function base64ToBytes(value) {
  const padded = value.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(value.length / 4) * 4, '=');
  return Uint8Array.from(atob(padded), (char) => char.charCodeAt(0));
}
