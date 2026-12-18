const CACHE_NAME = 'reloop-static-v1';
const OFFLINE_URL = '/offline.html';

const PRECACHE_ASSETS = [
    OFFLINE_URL,
    '/manifest.json',
    '/favicon.ico',
    '/images/icons/icon-192x192.png',
    '/images/icons/icon-512x512.png',
    '/images/icons/icon-512x512-maskable.png',
];

const AUTH_PATH_PREFIXES = [
    '/beranda',
    '/cari',
    '/aktivitas',
    '/streak',
    '/profil',
    '/pilih-kategori',
    '/pasang-barang',
    '/pengepul',
    '/setor',
    '/barang-saya',
    '/jual',
    '/barang',
    '/penjual',
    '/pesan',
    '/pesanan',
    '/laporan',
    '/laporkan',
    '/notifikasi',
    '/lokasi',
    '/wilayah',
    '/keluar',
    '/admin',
    '/mitra',
    '/masuk',
    '/daftar',
    '/lupa-sandi',
    '/atur-ulang-sandi',
    '/kata-sandi-diperbarui',
    '/verifikasi',
    '/selesai',
    '/api',
];

const MIDTRANS_DOMAINS = [
    'midtrans.com',
    'veritrans.co.id',
];

const STATIC_DESTINATIONS = new Set(['style', 'script', 'image', 'font', 'manifest']);
const STATIC_ASSET_PATTERN = /\.(?:css|js|mjs|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot)$/i;

function isMidtransHost(hostname) {
    const host = hostname.toLowerCase();
    return MIDTRANS_DOMAINS.some(
        (domain) => host === domain || host.endsWith(`.${domain}`)
    );
}

function isAuthProtectedPath(pathname) {
    return AUTH_PATH_PREFIXES.some(
        (prefix) => pathname === prefix || pathname.startsWith(`${prefix}/`)
    );
}

function isStaticAssetRequest(request, url) {
    if (url.pathname === '/sw.js') {
        return false;
    }

    return (
        STATIC_DESTINATIONS.has(request.destination) ||
        STATIC_ASSET_PATTERN.test(url.pathname)
    );
}

function isCacheableStaticResponse(response, url) {
    if (!response || !response.ok || response.type !== 'basic' || response.redirected) {
        return false;
    }

    const cacheControl = (response.headers.get('Cache-Control') || '').toLowerCase();
    if (cacheControl.includes('no-store') || cacheControl.includes('private')) {
        return false;
    }

    const contentType = (response.headers.get('Content-Type') || '').toLowerCase();
    if (contentType.includes('text/html')) {
        return false;
    }

    if (contentType.includes('application/json') && url.pathname !== '/manifest.json') {
        return false;
    }

    return true;
}

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            .then((cache) =>
                cache.addAll(
                    PRECACHE_ASSETS.map((assetUrl) =>
                        assetUrl === OFFLINE_URL
                            ? new Request(assetUrl, { cache: 'reload' })
                            : assetUrl
                    )
                )
            )
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((cacheNames) =>
                Promise.all(
                    cacheNames
                        .filter((name) => name !== CACHE_NAME)
                        .map((name) => caches.delete(name))
                )
            )
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    // Abaikan semua request non-GET (POST, PUT, PATCH, DELETE, dll.)
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    // Pengecualian eksplisit domain Midtrans / Veritrans agar Snap selalu langsung ke jaringan
    if (isMidtransHost(url.hostname)) {
        return;
    }

    // Abaikan request lintas origin
    if (url.origin !== self.location.origin) {
        return;
    }

    // Jangan pernah cache endpoint Livewire atau request XHR / X-Livewire
    if (
        url.pathname === '/livewire' ||
        url.pathname.startsWith('/livewire/') ||
        request.headers.has('X-Livewire') ||
        request.headers.get('X-Requested-With') === 'XMLHttpRequest'
    ) {
        return;
    }

    // Request navigasi: selalu ambil langsung dari jaringan (tidak pernah di-cache),
    // fallback ke /offline.html dari cache saat koneksi terputus
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() =>
                caches
                    .open(CACHE_NAME)
                    .then((cache) => cache.match(OFFLINE_URL))
                    .then((cached) => cached || caches.match(OFFLINE_URL))
                    .then(
                        (offlineResponse) =>
                            offlineResponse ||
                            new Response(
                                'Koneksi internet terputus. Silakan periksa jaringan Anda lalu coba lagi.',
                                {
                                    status: 503,
                                    statusText: 'Service Unavailable',
                                    headers: { 'Content-Type': 'text/plain; charset=utf-8' },
                                }
                            )
                    )
            )
        );
        return;
    }

    // Jangan pernah cache request yang membawa kredensial Authorization atau rute yang butuh autentikasi
    if (request.headers.has('Authorization') || isAuthProtectedPath(url.pathname)) {
        return;
    }

    // Strategi Cache-First khusus untuk aset statis (CSS, JS, gambar, font, manifest)
    if (isStaticAssetRequest(request, url)) {
        event.respondWith(
            caches.match(request).then((cachedResponse) => {
                if (cachedResponse) {
                    return cachedResponse;
                }

                return fetch(request)
                    .then((networkResponse) => {
                        if (isCacheableStaticResponse(networkResponse, url)) {
                            const responseToCache = networkResponse.clone();
                            caches
                                .open(CACHE_NAME)
                                .then((cache) => cache.put(request, responseToCache));
                        }

                        return networkResponse;
                    })
                    .catch(() => Response.error());
            })
        );
    }
});
