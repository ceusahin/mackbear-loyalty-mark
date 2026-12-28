(() => {
  const config = window.Mackbear || {};
  const displayModes = ['standalone', 'fullscreen', 'minimal-ui', 'window-controls-overlay'];
  const standalone = () => displayModes.some(mode => window.matchMedia('(display-mode: ' + mode + ')').matches) || window.navigator.standalone === true;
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

  function syncDisplayMode() {
    const isApp = standalone();
    document.documentElement.classList.toggle('pwa-app', isApp);
    if (isApp) {
      hideInstall();
      const dialog = document.getElementById('install-dialog');
      if (dialog?.open) {
        dialog.close();
      }
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    syncDisplayMode();
    window.addEventListener('pageshow', syncDisplayMode);
    displayModes.forEach(mode => {
      const media = window.matchMedia('(display-mode: ' + mode + ')');
      media.addEventListener?.('change', () => {
        syncDisplayMode();
        if (!standalone()) {
          document.querySelectorAll('[data-install]').forEach(el => { el.hidden = false; });
        }
        persistPwa();
      });
    });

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

    document.addEventListener('click', event => {
      const button = event.target.closest('[data-close]');
      if (button) button.closest('dialog')?.close();
    });

    document.addEventListener('click', async event => {
      const link = event.target.closest('[data-pwa-privacy]');
      if (!link || !standalone() || event.defaultPrevented || event.button !== 0 ||
          event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      try {
        const response = await fetch(link.href, { credentials: 'same-origin' });
        if (!response.ok) {
          throw new Error('Privacy page unavailable');
        }
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const content = page.querySelector('.privacy-page');
        if (!content) {
          throw new Error('Privacy content unavailable');
        }
        if (document.querySelector('.pwa-content-dialog[open]')) {
          return;
        }
        document.querySelector('.pwa-content-dialog')?.remove();
        content.querySelectorAll('a').forEach(anchor => anchor.remove());
        const dialog = document.createElement('dialog');
        dialog.className = 'modal pwa-content-dialog';
        dialog.setAttribute('aria-label', link.textContent.trim());
        const close = document.querySelector('#install-dialog [data-close]').cloneNode(true);
        close.setAttribute('aria-label', 'Kapat');
        dialog.append(close, document.importNode(content, true));
        close.addEventListener('click', () => {
          dialog.close();
          dialog.remove();
        });
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();
      } catch (_) {
        location.assign(link.href);
      }
    });

    document.querySelectorAll('[data-install]').forEach(button => {
      button.addEventListener('click', async () => {
        if (standalone()) {
          hideInstall();
          return;
        }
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

    document.addEventListener('submit', event => {
      const form = event.target.closest('form[data-confirm]');
      if (form && !window.confirm(form.dataset.confirm)) event.preventDefault();
    });

    document.addEventListener('change', event => {
      const el = event.target.closest('[data-autosubmit]');
      if (el?.form) el.form.submit();
    });

    if ('serviceWorker' in navigator && window.isSecureContext) {
      const base = (config.base || '/').replace(/\/$/, '');
      navigator.serviceWorker.register(base + '/sw.js', { scope: new URL(base + '/', location.origin).pathname })
        .catch(() => {});
    }
  });
})();
