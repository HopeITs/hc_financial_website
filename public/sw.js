/**
 * Hope Center Finance service worker (finance request of 2026-12-02, like HC Tracking's).
 *
 * It makes the site installable as the "HC Finance" app. It deliberately caches nothing and has no fetch handler:
 * every page is always fetched live, so nobody ever sees stale balances or works on an old copy offline.
 */

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
