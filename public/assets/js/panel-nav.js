(() => {
  const main = document.getElementById('panel-main');
  const skeleton = document.getElementById('panel-skeleton');
  if (!main || !skeleton) return;

  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebar-backdrop');
  let controller = null;
  let navigating = false;

  function menuLinks() {
    return document.querySelectorAll('.sidebar-logo, .sidebar nav a, .sidebar-bottom a');
  }

  function isPanelMenuLink(link) {
    if (!link || link.target === '_blank' || link.hasAttribute('download')) return false;
    const url = new URL(link.href, location.href);
    if (url.origin !== location.origin) return false;
    return url.pathname === '/panel' || url.pathname.startsWith('/panel/');
  }

  function setActive(url) {
    const path = new URL(url, location.href).pathname.replace(/\/+$/, '') || '/';
    document.querySelectorAll('.sidebar nav a').forEach(link => {
      const linkPath = new URL(link.href, location.href).pathname.replace(/\/+$/, '') || '/';
      const active = linkPath === '/panel'
        ? path === '/panel'
        : path === linkPath || path.startsWith(linkPath + '/');
      link.classList.toggle('active', active);
    });
  }

  function closeMenu() {
    sidebar?.classList.remove('open');
    if (backdrop) backdrop.hidden = true;
  }

  function showSkeleton() {
    main.setAttribute('aria-busy', 'true');
    main.replaceChildren(skeleton.content.cloneNode(true));
  }

  function wait(ms) {
    return new Promise(resolve => setTimeout(resolve, ms));
  }

  async function load(url, { push = true } = {}) {
    const target = new URL(url, location.href);
    if (navigating && controller) controller.abort();
    controller = new AbortController();
    navigating = true;
    closeMenu();
    setActive(target.href);
    showSkeleton();

    const started = Date.now();
    try {
      const response = await fetch(target.href, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        signal: controller.signal,
      });

      if (response.redirected) {
        location.assign(response.url);
        return;
      }
      if (!response.ok) {
        location.assign(target.href);
        return;
      }

      const html = await response.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const nextMain = doc.getElementById('panel-main');
      if (!nextMain) {
        location.assign(target.href);
        return;
      }

      const elapsed = Date.now() - started;
      if (elapsed < 320) await wait(320 - elapsed);

      document.title = doc.title;
      main.replaceChildren(...nextMain.childNodes);
      main.removeAttribute('aria-busy');
      if (push) history.pushState({ panel: true }, '', target.href);
      setActive(target.href);
      window.scrollTo(0, 0);
      document.dispatchEvent(new CustomEvent('panel:navigated', { detail: { url: target.href } }));
    } catch (error) {
      if (error.name === 'AbortError') return;
      location.assign(target.href);
    } finally {
      navigating = false;
    }
  }

  document.addEventListener('click', event => {
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0) return;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (![...menuLinks()].includes(link) || !isPanelMenuLink(link)) return;

    const url = new URL(link.href, location.href);
    event.preventDefault();
    if (url.pathname === location.pathname && url.search === location.search) {
      closeMenu();
      return;
    }
    load(url.href);
  });

  window.addEventListener('popstate', () => {
    if (!location.pathname.startsWith('/panel')) return;
    load(location.href, { push: false });
  });
})();
