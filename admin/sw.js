// Painel service worker: the app opens fast and says so when there is no internet.
// It keeps only the app's own files for this version (never data: /admin/api.php always goes to the server).
const VERSION = new URL(self.location.href).searchParams.get('v') || 'dev';
const CACHE = `painel-${VERSION}`;
const OFFLINE = '/admin/offline.html';

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((c) => c.addAll([OFFLINE, '/admin/icons/icon-192.png'])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    for (const key of await caches.keys()) if (key.startsWith('painel-') && key !== CACHE) await caches.delete(key);
    if (self.registration.navigationPreload) await self.registration.navigationPreload.enable();
    await self.clients.claim();
  })());
});

// Files whose URL changes with every deploy, so a cached copy is never stale.
const versioned = (url) => url.origin === self.location.origin && (
  /^\/admin\/js\/v[0-9a-f]{8}\//.test(url.pathname)
  || (/^\/(admin\/app\.css|marks\.css|page-copy\.js)$/.test(url.pathname) && url.searchParams.has('v'))
  || url.pathname.startsWith('/admin/icons/'));

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (req.mode === 'navigate' && url.origin === self.location.origin && /^\/admin\/(index\.php)?$/.test(url.pathname)) {
    event.respondWith((async () => {
      try { return (await event.preloadResponse) || await fetch(req); }
      catch { return (await caches.match(OFFLINE)) || Response.error(); }
    })());
    return;
  }
  if (versioned(url)) {
    event.respondWith((async () => {
      const cache = await caches.open(CACHE);
      const hit = await cache.match(req);
      if (hit) return hit;
      const res = await fetch(req);
      if (res.ok) cache.put(req, res.clone());
      return res;
    })());
  }
});
