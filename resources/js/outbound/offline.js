import decoder from './barcode-worker.js?worker&url';
import wasm from 'zxing-wasm/reader/zxing_reader.wasm?url';

const key = 'outbound-device';
const lifetime = 12 * 60 * 60 * 1000;

export function restoreDevice(root) {
    if (!root.offline) {
        localStorage.setItem(
            key,
            JSON.stringify({
                user: root.user,
                sheets: root.sheets,
                until: Date.now() + lifetime,
            }),
        );
        return;
    }
    const device = JSON.parse(localStorage.getItem(key) || 'null');
    if (!device?.user || !(device.until > Date.now())) {
        document.querySelector('#app').textContent =
            'Sambungkan internet lalu buka ulang scanner untuk memulai sesi offline.';
        throw Error('Offline session expired');
    }
    root.user = device.user;
    root.sheets = device.sheets;
}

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
    return new Promise((resolve) => {
        function check() {
            if (['activated', 'redundant'].includes(worker.state)) {
                worker.removeEventListener('statechange', check);
                resolve(worker.state === 'activated');
            }
        }
        worker.addEventListener('statechange', check);
        check();
    });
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
