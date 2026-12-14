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
    '/verifikasi',
    '/selesai',
    '/api',
];

const MIDTRANS_DOMAINS = [
    'midtrans.com',
    'veritrans.co.id',
];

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

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_ASSETS))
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

    // Jangan pernah cache endpoint Livewire
    if (url.pathname === '/livewire' || url.pathname.startsWith('/livewire/')) {
        return;
    }

    // Jangan pernah cache request yang membawa kredensial Authorization atau rute yang butuh autentikasi
    if (request.headers.has('Authorization') || isAuthProtectedPath(url.pathname)) {
        return;
    }
});
