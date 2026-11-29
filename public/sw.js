// Service worker PWA SDN 002 Karangmulya.
//
// Prinsip: saat online, halaman SELALU diambil dari server (data tugas & nilai harus selalu baru).
// Saat offline (PB-29, NFR-03):
// - halaman materi, kelas, tugas, Beranda, dan Tugas Saya yang pernah dibuka tampil dari simpanan,
//   diberi tanda supaya layout menampilkan pesan "Kamu sedang offline...";
// - file lampiran (PDF/gambar) yang pernah dibuka juga bisa dibuka lagi;
// - halaman lain menampilkan halaman "Tidak ada internet".
// Kiriman form (POST, mis. unggah foto tugas) tidak pernah disentuh.
// Simpanan halaman & file dihapus saat keluar akun (lihat resources/js/app.js), karena HP sering dipakai bergantian.

const VERSION = 'v3';
const STATIC_CACHE = `sdn002-static-${VERSION}`;
const PAGE_CACHE = 'sdn002-pages';
const FILE_CACHE = 'sdn002-files';
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/icons/icon-192.png'];

const MAX_PAGES = 40;
const MAX_FILES = 25;
const MAX_FILE_BYTES = 10 * 1024 * 1024;

// Halaman yang disimpan untuk dibaca offline
const OFFLINE_PAGES = [
    /^\/siswa\/(beranda|tugas)$/,
    /^\/kelas\/\d+$/,
    /^\/kelas\/\d+\/materi\/\d+$/,
    /^\/kelas\/\d+\/tugas\/\d+$/,
];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.addAll(PRECACHE)));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    const keep = [STATIC_CACHE, PAGE_CACHE, FILE_CACHE];
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((key) => !keep.includes(key)).map((key) => caches.delete(key)))),
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // CSS, JS, dan font hasil build (nama file berisi hash, tidak pernah berubah): ambil dari simpanan dulu
    if (url.pathname.startsWith('/build/')) {
        event.respondWith(cacheFirst(request, STATIC_CACHE));
        return;
    }

    // Lampiran materi/tugas/pengumuman (PDF, gambar) yang pernah dibuka
    if (/^\/lampiran\/\d+$/.test(url.pathname)) {
        event.respondWith(networkFirstFile(request));
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(networkFirstPage(request, url));
    }
});

async function cacheFirst(request, cacheName) {
    const cached = await caches.match(request);
    if (cached) {
        return cached;
    }

    const response = await fetch(request);
    if (response.ok) {
        const cache = await caches.open(cacheName);
        cache.put(request, response.clone());
    }

    return response;
}

async function networkFirstPage(request, url) {
    const keepForOffline = OFFLINE_PAGES.some((pattern) => pattern.test(url.pathname));

    try {
        const response = await fetch(request);
        // Hanya halaman yang benar-benar terbuka (bukan dialihkan ke Login/halaman lain, bukan error)
        if (keepForOffline && response.ok && !response.redirected && (response.headers.get('content-type') || '').includes('text/html')) {
            const cache = await caches.open(PAGE_CACHE);
            await cache.put(url.pathname, response.clone());
            trim(PAGE_CACHE, MAX_PAGES);
        }

        return response;
    } catch (error) {
        const cached = keepForOffline ? await caches.match(url.pathname, { cacheName: PAGE_CACHE }) : null;
        if (cached) {
            // Tandai salinan offline supaya layout menampilkan pesan offline (lihat resources/js/app.js)
            const html = (await cached.text()).replace('<body', '<body data-offline-copy');
            return new Response(html, { headers: { 'Content-Type': 'text/html; charset=UTF-8' } });
        }

        return caches.match(OFFLINE_URL);
    }
}

async function networkFirstFile(request) {
    try {
        const response = await fetch(request);
        const size = Number(response.headers.get('content-length') || 0);
        if (response.ok && !response.redirected && size <= MAX_FILE_BYTES) {
            const cache = await caches.open(FILE_CACHE);
            await cache.put(request.url, response.clone());
            trim(FILE_CACHE, MAX_FILES);
        }

        return response;
    } catch (error) {
        const cached = await caches.match(request.url, { cacheName: FILE_CACHE });
        return cached || caches.match(OFFLINE_URL);
    }
}

/** Buang simpanan paling lama kalau sudah melebihi batas. */
async function trim(cacheName, max) {
    const cache = await caches.open(cacheName);
    const keys = await cache.keys();
    await Promise.all(keys.slice(0, Math.max(0, keys.length - max)).map((key) => cache.delete(key)));
}
