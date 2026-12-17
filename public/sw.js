/*
 * Service worker IMPACT (PWA lapangan Mitra/Teknisi).
 *
 * 1. Halaman Mitra/Teknisi (/waspang/*, /teknisi/*): network-first; bila
 *    jaringan putus atau terlalu lambat, tampilkan salinan terakhir dari
 *    cache agar Mitra tetap bisa memotret dan menyimpan eviden di HP.
 *    Cache halaman dihapus saat logout atau saat akun di HP berganti.
 * 2. Aset build Vite (cache-first) dan pustaka CDN (stale-while-revalidate)
 *    agar tampilan tetap utuh saat offline.
 * 3. Background Sync: antrean eviden (public/pwa/evidence-store.js) dikirim
 *    saat koneksi kembali, termasuk ketika app sudah ditutup (Chrome Android).
 */
importScripts('/pwa/evidence-store.js');

const SHELL = 'impact-shell-v3';
const PAGES = 'impact-pages-v1';
const ASSETS = 'impact-assets-v1';
const KEEP = [SHELL, PAGES, ASSETS];
const OFFLINE_URL = '/offline.html';
const PAGE_PREFIXES = ['/waspang/', '/teknisi/'];
const DASHBOARD_FALLBACKS = ['/waspang/dashboard', '/teknisi/pt2/dashboard'];
const CDN_HOSTS = ['cdnjs.cloudflare.com', 'cdn.jsdelivr.net', 'fonts.googleapis.com', 'fonts.gstatic.com', 'code.jquery.com', 'unpkg.com'];
const NETWORK_TIMEOUT_MS = 8000;
const SYNC_TAG = 'impact-evidence-sync';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(SHELL)
            .then((cache) => cache.addAll([OFFLINE_URL, '/images/pwa/icon-192.png', '/images/pwa/icon-512.png']))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('impact-') && !KEEP.includes(key)).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

// ---------------------------------------------------------------------------
// Fetch
// ---------------------------------------------------------------------------

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);

    if (request.mode === 'navigate') {
        event.respondWith(handleNavigation(event, request, url));
        return;
    }

    if (url.origin === self.location.origin) {
        if (url.pathname.startsWith('/build/')) {
            event.respondWith(cacheFirst(request));
        } else if (url.pathname.startsWith('/images/') || url.pathname.startsWith('/pwa/') || url.pathname === '/favicon.ico') {
            event.respondWith(staleWhileRevalidate(event, request));
        }
        return;
    }

    if (CDN_HOSTS.includes(url.hostname)) {
        event.respondWith(staleWhileRevalidate(event, request));
    }
});

function isCacheablePage(url) {
    return url.origin === self.location.origin && PAGE_PREFIXES.some((prefix) => url.pathname.startsWith(prefix));
}

async function storePage(request, response) {
    const headers = new Headers(response.headers);
    headers.set('X-Impact-Cached-At', String(Date.now()));
    const body = await response.blob();
    const cache = await caches.open(PAGES);
    await cache.put(request.url, new Response(body, { status: response.status, statusText: response.statusText, headers }));
}

async function cachedPage(url) {
    const cache = await caches.open(PAGES);
    let cached = await cache.match(url.href);
    if (!cached && (url.pathname === '/dashboard' || url.pathname === '/')) {
        for (const path of DASHBOARD_FALLBACKS) {
            cached = await cache.match(new URL(path, self.location.origin).href);
            if (cached) break;
        }
    }
    if (!cached) return null;

    // Server-Timing bisa dibaca halaman (performance API) untuk menampilkan
    // penanda "mode offline" beserta waktu salinan.
    const headers = new Headers(cached.headers);
    headers.set('Server-Timing', `impact-offline;desc="${cached.headers.get('X-Impact-Cached-At') || ''}"`);
    return new Response(await cached.blob(), { status: 200, statusText: 'OK', headers });
}

async function offlinePage() {
    return (await caches.match(OFFLINE_URL)) || Response.error();
}

async function handleNavigation(event, request, url) {
    const cacheable = isCacheablePage(url) || url.pathname === '/dashboard';

    const network = fetch(request).then(async (response) => {
        if (isCacheablePage(url) && response.ok && response.type === 'basic' && !response.redirected) {
            event.waitUntil(storePage(request, response.clone()).catch(() => {}));
        }
        return response;
    });

    if (!cacheable) {
        return network.catch(offlinePage);
    }

    const timeout = new Promise((resolve) => setTimeout(() => resolve(null), NETWORK_TIMEOUT_MS));
    const first = await Promise.race([network.catch(() => null), timeout]);
    if (first) return first;

    const cached = await cachedPage(url);
    if (cached) {
        event.waitUntil(network.catch(() => {}));
        return cached;
    }

    try {
        return await network;
    } catch {
        return offlinePage();
    }
}

async function cacheFirst(request) {
    const cache = await caches.open(ASSETS);
    const cached = await cache.match(request);
    if (cached) return cached;
    const response = await fetch(request);
    if (response.ok) cache.put(request, response.clone()).catch(() => {});
    return response;
}

async function staleWhileRevalidate(event, request) {
    const cache = await caches.open(ASSETS);
    const cached = await cache.match(request);
    const network = fetch(request).then((response) => {
        if (response.ok || response.type === 'opaque') cache.put(request, response.clone()).catch(() => {});
        return response;
    });
    if (cached) {
        event.waitUntil(network.catch(() => {}));
        return cached;
    }
    return network;
}

// ---------------------------------------------------------------------------
// Antrean eviden
// ---------------------------------------------------------------------------

async function syncQueue() {
    const result = await self.ImpactEvidenceStore.sync({ fetch: self.fetch.bind(self) });
    if (result.offline && result.remaining > 0) {
        // Lempar agar browser menjadwalkan Background Sync ulang.
        throw new Error('Antrean eviden menunggu koneksi.');
    }
    return result;
}

self.addEventListener('sync', (event) => {
    if (event.tag === SYNC_TAG) {
        event.waitUntil(syncQueue());
    }
});

self.addEventListener('message', (event) => {
    const data = event.data || {};
    if (data.type === 'impact:clear-pages') {
        event.waitUntil(caches.delete(PAGES));
    } else if (data.type === 'impact:user') {
        event.waitUntil((async () => {
            const owner = await self.ImpactEvidenceStore.getMeta('pagesOwner');
            const current = data.userId == null ? null : String(data.userId);
            if (owner !== current) {
                await caches.delete(PAGES);
                await self.ImpactEvidenceStore.setMeta('pagesOwner', current);
            }
        })());
    } else if (data.type === 'impact:sync') {
        event.waitUntil(syncQueue().catch(() => {}));
    }
});

// ---------------------------------------------------------------------------
// Push notification (FCM data message → ditampilkan di sini)
// ---------------------------------------------------------------------------

self.addEventListener('push', (event) => {
    let payload = {};
    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = { data: { body: event.data ? event.data.text() : '' } };
    }
    const data = payload.data || payload.notification || payload;
    const title = data.title || 'IMPACT';

    event.waitUntil((async () => {
        await self.registration.showNotification(title, {
            body: data.body || '',
            icon: '/images/pwa/icon-192.png',
            badge: '/images/pwa/icon-192.png',
            tag: data.tag || undefined,
            // Bunyi + getar (Android). Di iPhone bunyi mengikuti Pengaturan → Notifikasi → IMPACT → Suara.
            renotify: !!data.tag,
            silent: false,
            vibrate: data.urgent === '1' || data.level === 'L4' ? [300, 120, 300, 120, 600] : [200, 100, 200],
            timestamp: Date.now(),
            // Eskalasi tingkat tertinggi dan TERLAMBAT tetap tampil sampai ditindak.
            requireInteraction: data.level === 'L4' || data.urgent === '1',
            data: { url: data.url || '/dashboard', id: data.id || null },
        });
        await updateAppBadge();
        // Aplikasi sedang terbuka: tampilkan juga pemberitahuan di layar + bunyi.
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        windows.forEach((client) => client.postMessage({ type: 'impact:push', title, body: data.body || '', url: data.url || '', urgent: data.urgent === '1' || data.level === 'L4' }));
    })());
});

/** Angka di ikon IMPACT (Layar Utama) = jumlah notifikasi yang belum dibuka. */
async function updateAppBadge() {
    try {
        if (!self.navigator.setAppBadge) return;
        const open = await self.registration.getNotifications();
        await (open.length ? self.navigator.setAppBadge(open.length) : self.navigator.clearAppBadge());
    } catch {
        // Badging API tidak tersedia: abaikan.
    }
}

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(updateAppBadge());
    const target = new URL((event.notification.data && event.notification.data.url) || '/dashboard', self.location.origin);
    const url = target.origin === self.location.origin ? target.href : self.location.origin + '/dashboard';

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of windows) {
            if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                await client.focus();
                if ('navigate' in client) return client.navigate(url);
                return undefined;
            }
        }
        return self.clients.openWindow(url);
    })());
});
