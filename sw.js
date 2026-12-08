// Keeps the site's styles, scripts and icons for use offline, and shows offline.html when there is no connection.
// Pages are never stored: they hold personal details, and prices and stock must be current.
const CACHE = 'smart-serve-v1';
const BASE = new URL('./', self.location).pathname;
const OFFLINE = BASE + 'offline.html';

self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE).then(cache => cache.addAll([OFFLINE, BASE + 'assets/icons/icon-192.png'])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', event => {
  event.waitUntil(caches.keys()
    .then(names => Promise.all(names.filter(name => name.startsWith('smart-serve-') && name !== CACHE).map(name => caches.delete(name))))
    .then(() => self.clients.claim()));
});

self.addEventListener('fetch', event => {
  const { request } = event;
  if (request.method !== 'GET') return;

  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
    return;
  }

  const url = new URL(request.url);
  if (url.origin !== self.location.origin || !/^assets\/(css|js|images|icons)\//.test(url.pathname.slice(BASE.length))) return;
  // The network comes first, so an update is never hidden by an old copy
  event.respondWith(fetch(request).then(response => {
    if (response.ok) {
      const copy = response.clone();
      event.waitUntil(caches.open(CACHE).then(cache => cache.put(request, copy)));
    }
    return response;
  }).catch(async () => (await caches.match(request)) || Response.error()));
});
