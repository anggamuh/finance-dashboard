import decoder from './barcode-worker.js?worker&url';
import wasm from 'zxing-wasm/reader/zxing_reader.wasm?url';

export async function prepareOffline(entry) {
    if (
        !navigator.serviceWorker ||
        (!entry.startsWith('https:') && !entry.startsWith('http:'))
    )
        return false;
    const filename = (url) =>
        new URL(url, location.href).pathname.split('/').pop();
    const css = document.querySelector(
        'link[rel=stylesheet][href*="/build/assets/index-"]',
    );
    if (!css) return false;
    const params = new URLSearchParams({
        js: filename(entry),
        css: filename(css.href),
        decoder: filename(decoder),
        wasm: filename(wasm),
    });
    const url = new URL('/outbound-sw.js?' + params, location.href).href;
    const registration = await navigator.serviceWorker.register(url, {
        scope: '/outbound/',
        updateViaCache: 'none',
    });
    const worker =
        registration.installing || registration.waiting || registration.active;
    if (!worker || worker.scriptURL !== url) return false;
    const active = await new Promise((resolve) => {
        function check() {
            if (['activated', 'redundant'].includes(worker.state)) {
                worker.removeEventListener('statechange', check);
                resolve(worker.state === 'activated');
            }
        }
        worker.addEventListener('statechange', check);
        check();
    });
    if (!active) return false;
    // Browsers can evict site data independently of the registration.
    const files = [...params.values()];
    const cache = await caches.open(
        'outbound-static-v1-pwa_' + files.join('_'),
    );
    await Promise.all(
        files.map(async (file) => {
            const path = '/build/assets/' + file;
            if (!(await cache.match(path))) await cache.add(path);
        }),
    );
    return true;
}

// An offline shell has no credentials. Only resume writes for the same account.
export async function refreshSession(root) {
    const response = await fetch(root.base + '/scanner', {
        cache: 'no-store',
        signal: AbortSignal.timeout(12000),
    });
    const doc = new DOMParser().parseFromString(
        await response.text(),
        'text/html',
    );
    const account = doc.querySelector('#app')?.dataset;
    const token = doc.querySelector('meta[name=csrf-token]')?.content;
    if (
        !response.ok ||
        response.redirected ||
        !token ||
        account?.user !== root.user ||
        account.sheets !== root.sheets
    )
        throw Error(
            'Masuk kembali dengan akun yang sama. Antrean tetap di HP.',
        );
    document.querySelector('meta[name=csrf-token]').content = token;
}
