(() => {
  const main = document.getElementById('panel-main');
  const nav = window.MackbearNavigation;
  if (!main || !nav) return;

  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebar-backdrop');
  let sequence = 0;
  let currentIndex = 0;

  function isPanelUrl(url) {
    if (url.origin !== location.origin) return false;
    const path = nav.localPath(url);
    if (path !== '/panel' && !path.startsWith('/panel/')) return false;
    return !path.endsWith('/giris') && !path.endsWith('/yazdir') && !path.endsWith('/csv');
  }

  function setActive(url) {
    const path = nav.localPath(url);
    document.querySelectorAll('.sidebar nav a').forEach(link => {
      const linkPath = nav.localPath(link.href);
      const active = linkPath === '/panel'
        ? path === '/panel'
        : path === linkPath || path.startsWith(linkPath + '/');
      link.classList.toggle('active', active);
      if (active) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    });
  }

  function closeMenu() {
    sidebar?.classList.remove('open');
    if (backdrop) backdrop.hidden = true;
  }

  function order(url) {
    const path = nav.localPath(url);
    const links = [...document.querySelectorAll('.sidebar nav a, .sidebar-bottom a')];
    return links.findIndex(link => {
      const linkPath = nav.localPath(link.href);
      return linkPath === '/panel' ? path === '/panel' : path === linkPath || path.startsWith(linkPath + '/');
    });
  }

  async function load(url, { push = true, direction = 'forward', scroll = 0 } = {}) {
    const id = ++sequence;
    closeMenu();
    nav.progress(true);

    try {
      const page = await nav.fetchPage(url, { panel: true });
      if (id !== sequence) return;

      const nextMain = page.doc.getElementById('panel-main');
      if (!page.ok || !nextMain || !isPanelUrl(new URL(page.url, location.href))) {
        location.assign(page.redirected ? page.url : url);
        return;
      }

      await nav.loadStyles(page.doc);
      if (id !== sequence) return;

      nav.progress(false);
      nav.syncDocument(page.doc);
      if (push) {
        nav.push(page.url);
        currentIndex = nav.historyIndex();
      }

      nav.slide(main, () => {
        main.replaceChildren(...nextMain.childNodes);
        setActive(page.url);
        document.dispatchEvent(new CustomEvent('panel:navigated', { detail: { url: page.url } }));
        return main;
      }, direction, scroll);
    } catch (_) {
      if (id === sequence) location.assign(url);
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    currentIndex = nav.historyIndex();
  });

  document.addEventListener('click', event => {
    const link = event.target.closest('.panel-shell a[href]');
    if (!nav.eligible(event, link)) return;
    const url = new URL(link.href, location.href);
    if (!isPanelUrl(url)) return;
    if (url.hash && url.pathname === location.pathname && url.search === location.search) return;

    event.preventDefault();
    if (url.pathname === location.pathname && url.search === location.search) {
      closeMenu();
      return;
    }

    nav.saveScroll();
    const from = order(location.href);
    const to = order(url.href);
    const direction = from >= 0 && to >= 0 && to < from ? 'back' : 'forward';
    load(url.href, { direction });
  });

  const prefetch = event => {
    const link = event.target.closest?.('.panel-shell a[href]');
    if (!link || link.target === '_blank' || link.hasAttribute('download')) return;
    const url = new URL(link.href, location.href);
    if (!isPanelUrl(url)) return;
    if (url.pathname === location.pathname && url.search === location.search) return;
    nav.fetchPage(url.href, { prefetch: true, panel: true }).catch(() => {});
  };
  document.addEventListener('pointerdown', prefetch, { passive: true });
  document.addEventListener('mouseover', event => {
    const link = event.target.closest?.('.panel-shell a[href]');
    if (link && !link.contains(event.relatedTarget)) prefetch(event);
  }, { passive: true });

  window.addEventListener('popstate', event => {
    if (!isPanelUrl(new URL(location.href))) {
      location.reload();
      return;
    }
    const index = Number.isInteger(event.state?.mbIndex) ? event.state.mbIndex : currentIndex - 1;
    const direction = index < currentIndex ? 'back' : 'forward';
    currentIndex = index;
    load(location.href, { push: false, direction, scroll: Number(event.state?.scroll) || 0 });
  });

  document.addEventListener('submit', () => nav.clear(), true);
})();
