// Only public, fingerprinted scanner assets. Never store authenticated HTML,
// CSRF tokens, sync responses, or other workspace pages in Cache Storage.
const params = new URL(self.location.href).searchParams;
const assets = ['js', 'css', 'decoder', 'wasm'].map((key) => params.get(key));
const allowed = [
    /^index-[\w-]+\.js$/,
    /^index-[\w-]+\.css$/,
    /^barcode-worker-[\w-]+\.js$/,
    /^zxing_reader-[\w-]+\.wasm$/,
];
if (assets.some((name, i) => !allowed[i].test(name)))
    throw Error('Invalid scanner assets');
const paths = assets.map((name) => '/build/assets/' + name);
const extras = [
    'manifest.webmanifest',
    'icon-180.png',
    'icon-192.png',
    'icon-512.png',
].map((file) => '/outbound-pwa/' + file);
const prefix = 'outbound-static-v1-';
const version = prefix + 'pwa_' + assets.join('_');
self.addEventListener('install', (event) =>
    event.waitUntil(
        (async () => {
            const cache = await caches.open(version);
            await cache.addAll(paths);
            // An icon download failure must not disable the scanner.
            await Promise.allSettled(extras.map((path) => cache.add(path)));
            await self.skipWaiting();
        })(),
    ),
);
self.addEventListener('activate', (event) =>
    event.waitUntil(
        (async () => {
            await self.clients.claim();
            for (const key of await caches.keys()) {
                if (key.startsWith(prefix) && key !== version)
                    await caches.delete(key);
            }
        })(),
    ),
);
function scanner() {
    return new Response(
        `<!doctype html><html lang="id"><head>
        <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#006049">
    <link rel="manifest" href="/outbound-pwa/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/outbound-pwa/icon-180.png">
        <meta name="csrf-token" content=""><title>Scan offline · Outbound</title>
        <link rel="stylesheet" href="${paths[1]}"></head>
        <body><div id="app" data-offline="1" data-base="/outbound" data-workspace="/workspace" data-page="scanner"></div>
        <script type="module" src="${paths[0]}"></script></body></html>`,
        {
            headers: {
                'Content-Type': 'text/html; charset=utf-8',
                'Cache-Control': 'no-store',
            },
        },
    );
}
self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);
    if (req.method !== 'GET' || url.origin !== self.location.origin) return;
    if (req.mode === 'navigate' && url.pathname === '/outbound/scanner') {
        event.respondWith(fetch(req).catch(scanner));
    } else if (
        (paths.includes(url.pathname) || extras.includes(url.pathname)) &&
        !url.search
    ) {
        event.respondWith(
            caches
                .open(version)
                .then(async (cache) => (await cache.match(req)) || fetch(req)),
        );
    }
});
