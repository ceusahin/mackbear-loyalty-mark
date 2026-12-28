document.addEventListener('DOMContentLoaded', () => {
  const main = document.querySelector('.auth-main');
  if (!main) return;

  const routes = [window.Mackbear.login, window.Mackbear.register, window.Mackbear.panelLogin]
    .filter(Boolean).map(url => new URL(url, location.href));
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  let busy = false;
  let queuedPop = null;

  const normalize = path => path.replace(/\/+$/, '') || '/';
  const isAuthUrl = url => url.origin === location.origin &&
    routes.some(route => normalize(route.pathname) === normalize(url.pathname));
  const isRegister = url => window.Mackbear.register &&
    normalize(new URL(url, location.href).pathname) === normalize(new URL(window.Mackbear.register, location.href).pathname);

  function initialize(container) {
    const standalone = window.MB?.standalone() || false;
    container.querySelectorAll('[data-pwa]').forEach(input => {
      input.value = standalone ? '1' : '0';
    });
    if (standalone && !location.pathname.endsWith('/panel/giris')) {
      container.querySelectorAll('[data-remember]').forEach(input => { input.checked = true; });
      container.querySelectorAll('[data-pwa-note]').forEach(el => { el.hidden = false; });
    }

    container.querySelectorAll('.auth-form').forEach(form => {
      form.addEventListener('submit', () => {
        const input = form.querySelector('[data-pwa]');
        if (input) input.value = (window.MB?.standalone() || false) ? '1' : '0';
      });
    });

    container.querySelectorAll('[data-toggle-password]').forEach(button => {
      button.addEventListener('click', () => {
        const input = button.parentElement.querySelector('input');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-label', show ? 'Şifreyi gizle' : 'Şifreyi göster');
      });
    });

    document.dispatchEvent(new CustomEvent('mackbear:auth-content'));
  }

  async function navigate(url, historyMode = 'push') {
    if (busy) {
      if (historyMode === 'pop') queuedPop = url;
      return;
    }
    busy = true;
    const previousUrl = location.href;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);

    try {
      const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'Accept': 'text/html' },
        signal: controller.signal,
      });
      clearTimeout(timeout);
      if (!response.ok) throw new Error('Navigation failed');

      const html = await response.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const incoming = doc.querySelector('.auth-main .auth-container');
      const finalUrl = response.url || url;
      if (!incoming || !isAuthUrl(new URL(finalUrl, location.href))) {
        location.assign(finalUrl);
        return;
      }

      const current = main.querySelector('.auth-container');
      const oldRect = current.getBoundingClientRect();
      const mainRect = main.getBoundingClientRect();

      if (historyMode === 'push') history.pushState({ mackbearAuth: true }, '', finalUrl);
      document.title = doc.title;
      const csrf = doc.querySelector('meta[name="csrf-token"]');
      if (csrf) document.querySelector('meta[name="csrf-token"]').content = csrf.content;

      incoming.querySelectorAll('[autofocus]').forEach(el => el.removeAttribute('autofocus'));
      window.scrollTo({ top: 0, behavior: 'instant' });
      main.replaceChildren(incoming);
      initialize(incoming);
      const newRect = incoming.getBoundingClientRect();

      if (!reduced.matches && incoming.animate) {
        const direction = isRegister(finalUrl) ? 1 : -1;
        const overlay = document.createElement('div');
        overlay.className = 'auth-transition-overlay';
        overlay.style.left = mainRect.left + 'px';
        overlay.style.width = mainRect.width + 'px';

        const makePanel = (container, rect) => {
          const panel = document.createElement('div');
          panel.className = 'auth-transition-panel';
          container.style.position = 'absolute';
          container.style.top = rect.top + 'px';
          container.style.left = (rect.left - mainRect.left) + 'px';
          container.style.width = rect.width + 'px';
          container.style.margin = '0';
          panel.appendChild(container);
          overlay.appendChild(panel);
          return panel;
        };

        const oldPanel = makePanel(current, oldRect);
        const newPanel = makePanel(incoming, newRect);
        oldPanel.inert = true;
        oldPanel.setAttribute('aria-hidden', 'true');
        document.body.appendChild(overlay);

        const options = {
          duration: 480,
          easing: 'cubic-bezier(.22, .8, .25, 1)',
          fill: 'both',
        };
        try {
          const animations = [
            oldPanel.animate([
              { transform: 'translate3d(0,0,0) scale(1)', opacity: 1 },
              { transform: `translate3d(${-direction * 100}%,0,0) scale(.97)`, opacity: .35 },
            ], options),
            newPanel.animate([
              { transform: `translate3d(${direction * 100}%,0,0) scale(.98)`, opacity: .35 },
              { transform: 'translate3d(0,0,0) scale(1)', opacity: 1 },
            ], options),
          ];
          await Promise.all(animations.map(animation => animation.finished));
        } finally {
          incoming.removeAttribute('style');
          main.replaceChildren(incoming);
          overlay.remove();
        }
      }

      const heading = incoming.querySelector('.auth-title');
      if (heading) {
        heading.setAttribute('tabindex', '-1');
        heading.focus({ preventScroll: true });
      }
    } catch (error) {
      location.assign(historyMode === 'pop' ? location.href : url);
      return;
    } finally {
      clearTimeout(timeout);
      busy = false;
      if (queuedPop) {
        const next = queuedPop;
        queuedPop = null;
        navigate(next, 'pop');
      }
    }
  }

  document.addEventListener('click', event => {
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 ||
        event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
        link.target === '_blank' || link.hasAttribute('download')) return;

    const url = new URL(link.href, location.href);
    if (!isAuthUrl(url)) return;
    if (normalize(url.pathname) === normalize(location.pathname)) return;

    event.preventDefault();
    if (!busy) navigate(url.href);
  });

  window.addEventListener('popstate', () => {
    const url = new URL(location.href);
    if (isAuthUrl(url)) navigate(url.href, 'pop');
    else location.reload();
  });
});
