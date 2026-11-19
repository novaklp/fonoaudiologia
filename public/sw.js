self.addEventListener('install',()=>self.skipWaiting());self.addEventListener('activate',event=>event.waitUntil(self.clients.claim()));
// Intentionally network-only: no patient data, authenticated HTML or API responses are cached.
self.addEventListener('fetch',()=>{});
