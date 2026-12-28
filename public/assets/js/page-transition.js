(() => {
  const key = 'mackbear-navigation';
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');

  function order(url) {
    const path = new URL(url, location.href).pathname.replace(/\/+$/, '');
    if (path.endsWith('/profil')) return 2;
    if (path.endsWith('/damgalarim/gecmis')) return 1;
    if (path.endsWith('/damgalarim')) return 0;
    return null;
  }

  function read() {
    try {
      const data = JSON.parse(sessionStorage.getItem(key) || 'null');
      if (data && Date.now() - data.time < 10000) return data;
    } catch (_) {}
    return null;
  }

  document.addEventListener('click', event => {
    const link = event.target.closest('.customer-shell a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 ||
        event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target === '_blank') return;
    const url = new URL(link.href, location.href);
    if (url.origin !== location.origin) return;
    const from = order(location.href);
    const to = order(url.href);
    if (from === null || to === null) return;
    try {
      sessionStorage.setItem(key, JSON.stringify({
        direction: link.classList.contains('back-link') || to < from ? 'back' : 'forward',
        time: Date.now(),
      }));
    } catch (_) {}
  });

  window.addEventListener('popstate', () => {
    try {
      sessionStorage.setItem(key, JSON.stringify({ direction: 'back', time: Date.now() }));
    } catch (_) {}
  });

  window.addEventListener('pagereveal', event => {
    if (!event.viewTransition) return;
    const data = read();
    if (reduced.matches) {
      event.viewTransition.skipTransition();
      return;
    }
    if (data) {
      document.documentElement.dataset.nav = data.direction;
      document.documentElement.classList.add('customer-transition');
    }
    event.viewTransition.finished.finally(() => {
      try { sessionStorage.removeItem(key); } catch (_) {}
    });
  });

  document.addEventListener('DOMContentLoaded', () => {
    const data = read();
    const main = document.querySelector('.customer-main');
    if (!data || !main || reduced.matches) return;

    // Browsers without cross-document view transitions animate the incoming content.
    if (!('onpagereveal' in window)) {
      main.classList.add(data.direction === 'back' ? 'enter-back' : 'enter-forward');
      main.addEventListener('animationend', () => {
        main.classList.remove('enter-forward', 'enter-back');
      }, { once: true });
      try { sessionStorage.removeItem(key); } catch (_) {}
    }
  });
})();
