const CACHE = 'mackbear-static-v38';
const BASE = new URL('./', self.location.href).pathname;
const OFFLINE = BASE + 'offline.html';
const ASSETS = [
  OFFLINE,
  BASE + 'assets/css/app.css?v=31',
  BASE + 'assets/css/profile.css?v=2',
  BASE + 'assets/js/profile.js?v=2',
  BASE + 'assets/js/register.js?v=5',
  BASE + 'assets/css/fonts.css',
  BASE + 'assets/js/app.js?v=4',
  BASE + 'assets/js/auth-transition.js?v=1',
  BASE + 'assets/js/page-transition.js?v=4',
  BASE + 'assets/js/customer.js?v=12',
  BASE + 'assets/js/panel.js?v=8',
  BASE + 'assets/js/panel-nav.js?v=2',
  BASE + 'assets/js/qr.js?v=2',
  BASE + 'assets/vendor/qrcode.js',
  BASE + 'assets/vendor/jsQR.js',
  BASE + 'assets/brand/icon-192.png?v=2',
  BASE + 'assets/brand/mackbear-wordmark.svg?v=1',
  BASE + 'assets/brand/mackbear-logo.png?v=2',
  BASE + 'assets/brand/mackbear-logo-light.png?v=2',
  BASE + 'assets/brand/mackbear-bear-light.png?v=1',
  BASE + 'assets/brand/mackbear-round.png?v=3',
  BASE + 'assets/brand/mackbear-round-light.png?v=3'
];

self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys.filter(key => key.startsWith('mackbear-') && key !== CACHE).map(key => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  const request = event.request;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
    return;
  }

  // Cache only public static assets. Personal account data always comes from the network.
  if (url.pathname.startsWith(BASE + 'assets/')) {
    const network = () => fetch(request).then(response => {
      if (response.ok) {
        const copy = response.clone();
        event.waitUntil(caches.open(CACHE).then(cache => cache.put(request, copy)));
      }
      return response;
    });

    if (url.searchParams.has('v')) {
      event.respondWith(
        caches.open(CACHE)
          .then(cache => cache.match(request))
          .then(cached => cached || network())
      );
      return;
    }

    event.respondWith(network().catch(() => caches.match(request)));
  }
});
