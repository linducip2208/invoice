import './bootstrap';

import Alpine from 'alpinejs';
import '@tabler/core/dist/js/tabler.min.js';

window.Alpine = Alpine;
Alpine.start();

// Persisted light/dark theme (theme name only — never secrets).
(() => {
  const key = 'invocely-theme';
  const root = document.documentElement;
  const apply = (t) => {
    root.setAttribute('data-bs-theme', t === 'dark' ? 'dark' : 'light');
    document.querySelectorAll('[data-theme-label]').forEach((el) => {
      el.textContent = t === 'dark' ? el.dataset.themeLabelDark || 'Light' : el.dataset.themeLabelLight || 'Dark';
    });
  };
  let theme = 'light';
  try {
    theme = localStorage.getItem(key) || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  } catch (e) { /* private mode */ }
  apply(theme);
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-theme-toggle]');
    if (!btn) return;
    theme = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem(key, theme); } catch (err) { /* ignore */ }
    apply(theme);
  });
})();

// Keyboard access to scrollable table regions (axe scrollable-region-focusable):
// any .table-responsive that actually overflows becomes focusable with a label.
function makeScrollableFocusable() {
  document.querySelectorAll('.table-responsive').forEach((el) => {
    if (el.scrollWidth > el.clientWidth + 1) {
      el.setAttribute('tabindex', '0');
      el.setAttribute('role', 'region');
      if (!el.getAttribute('aria-label')) el.setAttribute('aria-label', 'Scrollable table');
    } else {
      el.removeAttribute('tabindex');
      el.removeAttribute('role');
    }
  });
}
document.addEventListener('DOMContentLoaded', makeScrollableFocusable);
window.addEventListener('resize', makeScrollableFocusable);

// Prevent double-submit on financial forms (create invoice/payment/quote).
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-prevent-double-submit')) return;
  const btn = form.querySelector('[type="submit"]');
  if (form.dataset.submitted === '1') {
    e.preventDefault();
    return;
  }
  form.dataset.submitted = '1';
  if (btn) {
    btn.disabled = true;
    btn.classList.add('disabled');
  }
});

// ---------------------------------------------------------------------------
// PWA: install prompt + Web Push opt-in (see components/tabler/pwa.blade.php)
// ---------------------------------------------------------------------------
(() => {
  const onReady = (fn) => (
    document.readyState === 'loading'
      ? document.addEventListener('DOMContentLoaded', fn)
      : fn()
  );

  // ---- Install button (Chrome/Edge/Android) -------------------------------
  let installEvent = null;
  const installButtons = () => document.querySelectorAll('[data-install-app]');

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installEvent = event;
    installButtons().forEach((btn) => { btn.hidden = false; });
  });

  window.addEventListener('appinstalled', () => {
    installEvent = null;
    installButtons().forEach((btn) => { btn.hidden = true; });
  });

  // ---- Web Push -----------------------------------------------------------
  const TEXT = {
    on: ['Nonaktifkan notifikasi', 'Notifikasi aktif di perangkat ini.'],
    off: ['Aktifkan notifikasi', 'Belum aktif di perangkat ini.'],
    denied: ['Aktifkan notifikasi', 'Izin notifikasi diblokir. Izinkan lewat pengaturan situs di browser.'],
    unsupported: ['Aktifkan notifikasi', 'Browser ini tidak mendukung notifikasi push.'],
    error: ['Aktifkan notifikasi', 'Gagal mengubah status notifikasi. Coba lagi.'],
  };

  const pushRoot = () => document.querySelector('[data-push-root]');
  const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

  const request = (url, method, body) => fetch(url, {
    method,
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-TOKEN': csrfToken(),
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  });

  const renderPushState = (root, state) => {
    const [labelText, statusText] = TEXT[state] || ['', ''];
    root.dataset.pushState = state;
    const label = root.querySelector('[data-push-label]');
    const status = root.querySelector('[data-push-status]');
    const button = root.querySelector('[data-push-toggle]');
    if (label) label.textContent = labelText;
    if (status) status.textContent = statusText;
    if (button) button.setAttribute('aria-pressed', state === 'on' ? 'true' : 'false');
  };

  const base64ToBytes = (value) => {
    const padded = (value + '='.repeat((4 - (value.length % 4)) % 4))
      .replace(/-/g, '+')
      .replace(/_/g, '/');
    return Uint8Array.from(atob(padded), (char) => char.charCodeAt(0));
  };

  const withTimeout = (promise, ms) => Promise.race([
    promise,
    new Promise((_, reject) => {
      setTimeout(() => reject(new Error('timeout')), ms);
    }),
  ]);

  const subscribeUrl = (root) => root.dataset.subscribeUrl;

  async function enablePush(root) {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
      renderPushState(root, 'unsupported');
      return;
    }

    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
      renderPushState(root, 'denied');
      return;
    }

    let key = root.dataset.vapidKey;
    if (!key && root.dataset.keyUrl) {
      const response = await request(root.dataset.keyUrl, 'GET');
      if (!response.ok) throw new Error('vapid-key');
      const payload = await response.json();
      key = payload.publicKey || '';
      root.dataset.vapidKey = key;
    }
    if (!key) throw new Error('vapid-missing');

    const registration = await withTimeout(navigator.serviceWorker.ready, 8000);
    let subscription = await registration.pushManager.getSubscription();

    if (!subscription) {
      subscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: base64ToBytes(key),
      });
    }

    const response = await request(subscribeUrl(root), 'POST', subscription.toJSON());
    if (!response.ok) throw new Error('subscribe-failed');

    renderPushState(root, 'on');
  }

  async function disablePush(root) {
    const registration = await navigator.serviceWorker.getRegistration();
    const subscription = registration ? await registration.pushManager.getSubscription() : null;

    if (subscription) {
      await request(root.dataset.unsubscribeUrl, 'DELETE', { endpoint: subscription.endpoint })
        .catch(() => {});
      await subscription.unsubscribe().catch(() => {});
    }

    renderPushState(root, 'off');
  }

  document.addEventListener('click', async (event) => {
    const installBtn = event.target.closest('[data-install-app]');
    if (installBtn) {
      event.preventDefault();
      if (!installEvent) return;
      installEvent.prompt();
      try {
        await installEvent.userChoice;
      } catch (err) { /* dismissed */ }
      installEvent = null;
      installButtons().forEach((btn) => { btn.hidden = true; });
      return;
    }

    const toggle = event.target.closest('[data-push-toggle]');
    if (!toggle || toggle.disabled) return;

    const root = pushRoot();
    if (!root) return;

    toggle.disabled = true;
    try {
      if (root.dataset.pushState === 'on') {
        await disablePush(root);
      } else {
        await enablePush(root);
      }
    } catch (err) {
      renderPushState(root, 'error');
    } finally {
      toggle.disabled = false;
    }
  });

  onReady(async () => {
    const root = pushRoot();
    if (!root) return;

    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
      renderPushState(root, 'unsupported');
      return;
    }

    try {
      const registration = await navigator.serviceWorker.getRegistration();
      const subscription = registration ? await registration.pushManager.getSubscription() : null;
      renderPushState(root, subscription ? 'on' : 'off');
    } catch (err) {
      renderPushState(root, 'off');
    }
  });
})();
