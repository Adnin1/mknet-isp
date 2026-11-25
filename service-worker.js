// MK Net ISP — Single Authoritative Service Worker (v4)
// - Network-only for every private, financial, authenticated and API route.
// - Same-origin GET requests only; never intercepts POST/PUT/PATCH/DELETE.
// - Cache reads/writes are scoped to MK Net's own cache namespace.
// - Activation deletes ONLY old MK Net caches (prefix "mknet-"), never other apps' caches.
const CACHE_PREFIX = 'mknet-';
const CACHE_NAME = 'mknet-static-v4';
const OFFLINE_URL = new URL('offline.html', self.registration.scope).href;

const PRECACHE_ASSETS = [
  OFFLINE_URL,
  new URL('assets/style.css', self.registration.scope).href,
  new URL('assets/images/icon-192.png', self.registration.scope).href
];

// Private route inventory (derived from the admin/ and pages/ trees). Never cached.
const PRIVATE_ROUTE_PATTERN = /\/(admin|api|actions)\/|\/(selfcare|dashboard|invoice|paybill|payment|checkout|recharge|login|logout|register|forgot|reset|profile|tickets?|account|billing|usage|referral|loyalty|notifications?)[^/]*$/i;
const STATIC_ASSET_PATTERN = /\.(css|js|png|jpg|jpeg|gif|svg|webp|ico|woff2?)$/i;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(PRECACHE_ASSETS))
      .catch(() => undefined)
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(
        keys
          .filter((key) => key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME)
          .map((key) => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});

function matchOwnCache(request) {
  return caches.open(CACHE_NAME).then((cache) => cache.match(request));
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;           // third-party: browser default
  if (PRIVATE_ROUTE_PATTERN.test(url.pathname)) return;        // private: network-only
  if (url.pathname.endsWith('.php') && url.search) return;     // dynamic queries: network-only

  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(() => matchOwnCache(OFFLINE_URL).then((r) => r || Response.error()))
    );
    return;
  }

  if (STATIC_ASSET_PATTERN.test(url.pathname)) {
    event.respondWith(
      matchOwnCache(req).then((cached) => {
        const network = fetch(req).then((response) => {
          if (response && response.ok && response.type === 'basic') {
            const copy = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(req, copy));
          }
          return response;
        });
        return cached || network.catch(() => Response.error());
      })
    );
  }
});
