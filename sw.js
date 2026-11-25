// MK Net ISP — Legacy Service Worker Deprecation & Cleanup Stub
// This file safely unregisters any legacy sw.js registration and clears old caches.
self.addEventListener('install', () => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys.filter((k) => k.startsWith('mknet-') && k !== 'mknet-static-v4').map((k) => caches.delete(k))
      )
    ).then(() => {
      return self.registration.unregister();
    })
  );
});
