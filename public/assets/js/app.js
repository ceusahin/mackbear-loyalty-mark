(() => {
  const config = window.Mackbear || {};
  const standalone = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  let deferredInstall = null;
  let toastTimer;

  function toast(message) {
    const el = document.getElementById('toast');
    if (!el) return;
    el.textContent = message;
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { el.hidden = true; }, 3500);
  }

  async function api(url, options = {}) {
    const method = options.method || 'GET';
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 12000);
    try {
      const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
          ...(method !== 'GET' ? { 'Content-Type': 'application/json' } : {}),
        },
        body: method !== 'GET' ? JSON.stringify(options.body || {}) : undefined,
        signal: controller.signal,
      });

      if (response.status === 401 || response.status === 419) {
        const login = location.pathname.includes('/panel') ? config.panelLogin : config.login;
        window.location.assign(login);
        throw new Error('Oturumunuz sona erdi. Lütfen tekrar giriş yapın.');
      }

      let data = {};
      try { data = await response.json(); } catch (_) {}
      if (!response.ok) {
        const first = data.errors ? Object.values(data.errors).flat()[0] : null;
        const error = new Error(first || data.message || 'İşlem tamamlanamadı. Lütfen tekrar deneyin.');
        error.status = response.status;
        throw error;
      }
      return data;
    } catch (error) {
      if (error.name === 'AbortError' || error instanceof TypeError) {
        throw new Error('Bağlantı kurulamadı. İnternet bağlantınızı kontrol edin.');
      }
      throw error;
    } finally {
      clearTimeout(timer);
    }
  }

  window.MB = { api, toast, standalone };

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstall = event;
  });

  function hideInstall() {
    document.querySelectorAll('[data-install]').forEach(el => { el.hidden = true; });
  }

  async function persistPwa() {
    if (!config.customer || !standalone()) return;
    try { await api(config.persist, { method: 'POST' }); } catch (_) {}
  }

  window.addEventListener('appinstalled', () => {
    deferredInstall = null;
    hideInstall();
    persistPwa();
  });

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-pwa]').forEach(input => {
      input.value = standalone() ? '1' : '0';
    });

    if (standalone() && !location.pathname.includes('/panel/giris')) {
      document.querySelectorAll('[data-remember]').forEach(input => { input.checked = true; });
      document.querySelectorAll('[data-pwa-note]').forEach(el => { el.hidden = false; });
      hideInstall();
      persistPwa();
    }

    document.querySelectorAll('.auth-form').forEach(form => {
      form.addEventListener('submit', () => {
        form.querySelector('[data-pwa]').value = standalone() ? '1' : '0';
      });
    });

    document.querySelectorAll('[data-toggle-password]').forEach(button => {
      button.addEventListener('click', () => {
        const input = button.parentElement.querySelector('input');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-label', show ? 'Şifreyi gizle' : 'Şifreyi göster');
      });
    });

    document.querySelectorAll('[data-close]').forEach(button => {
      button.addEventListener('click', () => button.closest('dialog')?.close());
    });

    document.querySelectorAll('[data-install]').forEach(button => {
      button.addEventListener('click', async () => {
        if (deferredInstall) {
          deferredInstall.prompt();
          await deferredInstall.userChoice;
          deferredInstall = null;
          return;
        }
        const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) ||
          (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        document.getElementById('ios-instructions').hidden = !ios;
        if (!ios) {
          document.getElementById('install-description').textContent =
            'Mackbear Club uygulamasını eklemek için tarayıcınızın menüsünü açın ve "Uygulamayı yükle" veya "Ana ekrana ekle" seçeneğini kullanın.';
        }
        document.getElementById('install-dialog').showModal();
      });
    });

    document.querySelectorAll('form[data-confirm]').forEach(form => {
      form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
      });
    });

    document.querySelectorAll('[data-autosubmit]').forEach(el => {
      el.addEventListener('change', () => el.form.submit());
    });

    if ('serviceWorker' in navigator && window.isSecureContext) {
      const base = (config.base || '/').replace(/\/$/, '');
      navigator.serviceWorker.register(base + '/sw.js', { scope: new URL(base + '/', location.origin).pathname })
        .catch(() => {});
    }
  });
})();
