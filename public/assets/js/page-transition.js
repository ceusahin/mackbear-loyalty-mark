(() => {
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  const cache = new Map();
  let finishAnimation = null;
  let loadingTimer = null;

  const normalize = path => path.replace(/\/+$/, '') || '/';
  const base = () => normalize(new URL(window.Mackbear?.base || '/', location.href).pathname);
  const localPath = url => {
    const path = normalize(new URL(url, location.href).pathname);
    const prefix = base();
    if (prefix !== '/' && (path === prefix || path.startsWith(prefix + '/'))) {
      return path.slice(prefix.length) || '/';
    }
    return path;
  };

  function progress(show) {
    clearTimeout(loadingTimer);
    let bar = document.getElementById('navigation-progress');
    if (!show) {
      bar?.remove();
      document.querySelectorAll('[data-navigation-loading]').forEach(el => {
        el.removeAttribute('data-navigation-loading');
        el.removeAttribute('aria-busy');
      });
      return;
    }
    const main = document.querySelector('.customer-main, #panel-main');
    if (main) {
      main.setAttribute('data-navigation-loading', '');
      main.setAttribute('aria-busy', 'true');
    }
    loadingTimer = setTimeout(() => {
      if (!document.getElementById('navigation-progress')) {
        bar = document.createElement('div');
        bar.id = 'navigation-progress';
        bar.setAttribute('aria-hidden', 'true');
        document.body.appendChild(bar);
      }
    }, 120);
  }

  function fetchPage(url, { prefetch = false, panel = false } = {}) {
    const target = new URL(url, location.href);
    target.hash = '';
    const key = target.href;
    const existing = cache.get(key);
    if (existing && Date.now() - existing.time < 8000) {
      if (!prefetch) cache.delete(key);
      return existing.promise;
    }

    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 10000);
    const headers = { Accept: 'text/html' };
    if (panel) headers['X-Requested-With'] = 'XMLHttpRequest';

    const promise = fetch(key, {
      credentials: 'same-origin',
      cache: 'no-store',
      headers,
      signal: controller.signal,
    }).then(async response => {
      const html = await response.text();
      return {
        ok: response.ok,
        redirected: response.redirected,
        url: response.url || key,
        doc: new DOMParser().parseFromString(html, 'text/html'),
      };
    }).catch(error => {
      cache.delete(key);
      throw error;
    }).finally(() => clearTimeout(timeout));

    cache.set(key, { time: Date.now(), promise });
    if (!prefetch) {
      // A navigation consumes the response; subsequent visits must fetch fresh data.
      cache.delete(key);
    }
    return promise;
  }

  async function loadStyles(doc) {
    const links = [...doc.querySelectorAll('link[rel="stylesheet"]')];
    await Promise.all(links.map(link => {
      if ([...document.querySelectorAll('link[rel="stylesheet"]')].some(current => current.href === link.href)) {
        return Promise.resolve();
      }
      return new Promise(resolve => {
        const copy = document.createElement('link');
        copy.rel = 'stylesheet';
        copy.href = link.href;
        copy.onload = resolve;
        copy.onerror = resolve;
        document.head.appendChild(copy);
      });
    }));
  }

  function syncDocument(doc) {
    document.title = doc.title;
    const csrf = doc.querySelector('meta[name="csrf-token"]');
    const current = document.querySelector('meta[name="csrf-token"]');
    if (csrf && current) current.content = csrf.content;
  }

  function slide(main, update, direction, scroll = 0) {
    finishAnimation?.();
    const animate = !reduced.matches && typeof main.animate === 'function';
    let overlay = null;
    let oldPanel = null;

    if (animate) {
      const customer = main.classList.contains('customer-main');
      const shell = customer ? main.closest('.customer-shell') : main;
      const bounds = (shell || main).getBoundingClientRect();
      const oldRect = main.getBoundingClientRect();
      const header = document.querySelector(customer ? '.customer-header' : '.panel-topbar');
      const headerBottom = header ? header.getBoundingClientRect().bottom : 0;
      const top = Math.max(0, Math.min(window.innerHeight, headerBottom));

      overlay = document.createElement('div');
      overlay.className = 'menu-transition-overlay';
      overlay.setAttribute('aria-hidden', 'true');
      overlay.inert = true;
      overlay.style.left = `${bounds.left}px`;
      overlay.style.width = `${bounds.width}px`;
      overlay.style.top = `${top}px`;

      oldPanel = document.createElement('div');
      oldPanel.className = 'menu-transition-panel';
      oldPanel.style.background = getComputedStyle(customer && shell ? shell : document.body).backgroundColor;

      const clone = main.cloneNode(true);
      const sourceCanvases = main.querySelectorAll('canvas');
      clone.querySelectorAll('canvas').forEach((canvas, index) => {
        try {
          canvas.getContext('2d')?.drawImage(sourceCanvases[index], 0, 0);
        } catch (_) {}
      });
      clone.removeAttribute('id');
      clone.removeAttribute('aria-busy');
      clone.removeAttribute('data-navigation-loading');
      clone.querySelectorAll('[id]').forEach(el => el.removeAttribute('id'));
      clone.querySelectorAll('dialog').forEach(dialog => dialog.remove());
      Object.assign(clone.style, {
        position: 'absolute',
        top: `${oldRect.top - top}px`,
        left: `${oldRect.left - bounds.left}px`,
        width: `${oldRect.width}px`,
        height: `${oldRect.height}px`,
        margin: '0',
      });
      oldPanel.appendChild(clone);
      overlay.appendChild(oldPanel);
    }

    const next = update();
    window.scrollTo({ top: scroll, behavior: 'instant' });

    if (!animate || !next) return;

    document.body.appendChild(overlay);
    document.documentElement.classList.add('menu-transitioning');
    const sign = direction === 'back' ? -1 : 1;
    const options = { duration: 340, easing: 'cubic-bezier(.22,.8,.25,1)', fill: 'both' };
    const animations = [
      oldPanel.animate([
        { transform: 'translate3d(0,0,0)' },
        { transform: `translate3d(${-sign * 100}%,0,0)` },
      ], options),
      next.animate([
        { transform: `translate3d(${sign * 100}%,0,0)` },
        { transform: 'translate3d(0,0,0)' },
      ], options),
    ];

    let done = false;
    let fallback = null;
    const finish = () => {
      if (done) return;
      done = true;
      clearTimeout(fallback);
      animations.forEach(animation => animation.cancel());
      overlay.remove();
      document.documentElement.classList.remove('menu-transitioning');
      if (finishAnimation === finish) finishAnimation = null;
    };
    finishAnimation = finish;
    fallback = setTimeout(finish, options.duration + 250);
    Promise.all(animations.map(animation => animation.finished)).then(finish, finish);
  }

  function historyIndex() {
    return Number.isInteger(history.state?.mbIndex) ? history.state.mbIndex : 0;
  }

  function saveScroll() {
    try {
      history.replaceState({ ...(history.state || {}), mbIndex: historyIndex(), scroll: window.scrollY }, '');
    } catch (_) {}
  }

  function push(url) {
    history.pushState({ mbIndex: historyIndex() + 1, scroll: 0 }, '', url);
  }

  function eligible(event, link) {
    if (!link || event.defaultPrevented || (event.type === 'click' && event.button !== 0) ||
        event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
        (link.target && link.target !== '_self') || link.hasAttribute('download') ||
        link.hasAttribute('data-pwa-privacy')) return false;
    const href = link.getAttribute('href');
    if (!href || href.startsWith('#')) return false;
    const url = new URL(link.href, location.href);
    return url.origin === location.origin;
  }

  window.MackbearNavigation = {
    fetchPage, loadStyles, syncDocument, slide, progress, push, saveScroll,
    historyIndex, eligible, localPath,
    clear: () => cache.clear(),
  };

  document.addEventListener('DOMContentLoaded', () => {
    saveScroll();
    if (!document.querySelector('.customer-shell')) return;

    const routes = ['/damgalarim', '/damgalarim/gecmis', '/profil'];
    const isCustomerUrl = url => url.origin === location.origin && routes.includes(localPath(url));
    let sequence = 0;
    let currentIndex = historyIndex();

    const order = url => {
      const path = localPath(url);
      if (path === '/profil') return 2;
      if (path === '/damgalarim/gecmis') return 1;
      return 0;
    };

    async function navigate(url, { pop = false, direction = 'forward', scroll = 0 } = {}) {
      const id = ++sequence;
      progress(true);
      try {
        const page = await fetchPage(url);
        if (id !== sequence) return;
        const incoming = page.doc.querySelector('.customer-main');
        const finalUrl = new URL(page.url, location.href);
        if (!page.ok || !incoming || !isCustomerUrl(finalUrl)) {
          location.assign(page.redirected ? finalUrl.href : url);
          return;
        }

        await loadStyles(page.doc);
        if (id !== sequence) return;

        document.querySelectorAll('dialog[open]').forEach(dialog => {
          if (dialog.id !== 'request-dialog') dialog.close();
        });

        if (!pop) {
          push(finalUrl.href);
          currentIndex = historyIndex();
        }
        syncDocument(page.doc);
        progress(false);

        const main = document.querySelector('.customer-main');
        slide(main, () => {
          main.replaceWith(incoming);
          document.querySelectorAll('.dock a.dock-item').forEach(link => {
            const path = localPath(finalUrl);
            const linkPath = localPath(link.href);
            const active = linkPath === '/damgalarim'
              ? path === '/damgalarim' || path === '/damgalarim/gecmis'
              : path === linkPath;
            link.classList.toggle('active', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
          });

          let initial = null;
          const config = page.doc.getElementById('customer-config');
          if (config) {
            try {
              new Function(config.textContent)();
              initial = window.CustomerConfig?.initial ?? null;
            } catch (_) {}
          }

          if (window.MB?.standalone()) {
            incoming.querySelectorAll('[data-install]').forEach(el => { el.hidden = true; });
          }
          document.dispatchEvent(new CustomEvent('customer:navigated', { detail: { initial } }));
          return incoming;
        }, direction, scroll);

        incoming.setAttribute('tabindex', '-1');
        incoming.focus({ preventScroll: true });
      } catch (_) {
        if (id === sequence) location.assign(url);
      }
    }

    document.addEventListener('click', event => {
      const link = event.target.closest('.customer-shell a[href]');
      if (!eligible(event, link)) return;
      const url = new URL(link.href, location.href);
      if (!isCustomerUrl(url)) return;
      if (url.hash && normalize(url.pathname) === normalize(location.pathname) && url.search === location.search) return;

      event.preventDefault();
      if (url.pathname === location.pathname && url.search === location.search) {
        window.scrollTo({ top: 0, behavior: reduced.matches ? 'instant' : 'smooth' });
        return;
      }

      saveScroll();
      const from = order(location.href);
      const to = order(url.href);
      const direction = link.classList.contains('back-link') || to < from ? 'back' : 'forward';
      navigate(url.href, { direction });
    });

    const prefetch = event => {
      const link = event.target.closest?.('.customer-shell a[href]');
      if (!link || link.target === '_blank' || link.hasAttribute('download')) return;
      const url = new URL(link.href, location.href);
      if (!isCustomerUrl(url)) return;
      if (url.pathname === location.pathname && url.search === location.search) return;
      fetchPage(url.href, { prefetch: true }).catch(() => {});
    };
    document.addEventListener('pointerdown', prefetch, { passive: true });
    document.addEventListener('mouseover', event => {
      if (event.target.closest?.('.customer-shell a[href]') && !event.relatedTarget?.closest?.('.customer-shell a[href]')) {
        prefetch(event);
      }
    }, { passive: true });

    const warm = () => {
      if (document.hidden || navigator.connection?.saveData) return;
      document.querySelectorAll('.dock a[href]').forEach(link => {
        const url = new URL(link.href, location.href);
        if (isCustomerUrl(url) && url.pathname !== location.pathname) {
          fetchPage(url.href, { prefetch: true }).catch(() => {});
        }
      });
    };
    setTimeout(warm, 700);

    window.addEventListener('popstate', event => {
      const url = new URL(location.href);
      if (!isCustomerUrl(url)) {
        location.reload();
        return;
      }
      const index = Number.isInteger(event.state?.mbIndex) ? event.state.mbIndex : currentIndex - 1;
      const direction = index < currentIndex ? 'back' : 'forward';
      currentIndex = index;
      navigate(url.href, { pop: true, direction, scroll: Number(event.state?.scroll) || 0 });
    });

    document.addEventListener('submit', () => cache.clear(), true);
  });
})();
