/* App service worker: makes the site installable and shows an offline page
   when there is no connection. Pages always load fresh from the server. */
const CACHE = 'site-app-v1';
const OFFLINE_URL = '/offline.html';
const STATIC_EXT = /\.(css|js|png|jpe?g|gif|webp|svg|ico|woff2?|ttf)$/i;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE)
      .then((cache) => fetch(OFFLINE_URL, { credentials: 'include' })
        .then((res) => { if (res.ok) return cache.put(OFFLINE_URL, res); }))
      .catch(() => {})
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (url.pathname.startsWith('/admin')) return;

  // Pages: always from the network, offline page if there is no connection.
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match(OFFLINE_URL)));
    return;
  }

  // Images, CSS, JS, fonts: show the cached copy fast, refresh it in the background.
  if (STATIC_EXT.test(url.pathname)) {
    event.respondWith(
      caches.open(CACHE).then((cache) =>
        cache.match(req).then((cached) => {
          const network = fetch(req).then((res) => {
            const type = res.headers.get('content-type') || '';
            if (res.ok && !type.includes('text/html')) cache.put(req, res.clone());
            return res;
          }).catch(() => cached);
          return cached || network;
        })
      )
    );
  }
});
