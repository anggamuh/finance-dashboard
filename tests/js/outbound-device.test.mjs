import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { restoreDevice, rememberDevice, savedDevice } from '../../resources/js/outbound/device.js';

test('offline access beyond 12 hours is opt-in, reversible and account specific', (t) => {
    const storage = new Map();
    const root = { user: '17', sheets: '1' };
    Object.defineProperty(globalThis, 'localStorage', {
        configurable: true,
        value: {
            getItem: (key) => storage.get(key),
            setItem: (key, value) => storage.set(key, value),
        },
    });
    globalThis.document = { querySelector: () => ({}) };
    t.after(() => {
        delete globalThis.localStorage;
        delete globalThis.document;
    });
    const now = t.mock.method(Date, 'now', () => 0);
    assert.equal(restoreDevice(root), false);
    now.mock.mockImplementation(() => 13 * 3600000);
    assert.throws(() => restoreDevice({ offline: '1' }), /expired/);
    rememberDevice(root, true);
    now.mock.mockImplementation(() => 48 * 3600000);
    const offline = { offline: '1' };
    assert.equal(restoreDevice(offline), true);
    assert.equal(offline.user, '17');
    assert.equal(restoreDevice(root), true);
    rememberDevice(root, false);
    assert.ok(savedDevice().until > Date.now());
    rememberDevice(root, true);
    assert.equal(restoreDevice({ ...root, user: '18' }), false);
    storage.clear();
    assert.throws(() => restoreDevice({ offline: '1' }), /expired/);
});

test('PWA launches the scanner with matching PNG icons', () => {
    const dir = 'public/outbound-pwa/';
    const app = JSON.parse(readFileSync(dir + 'manifest.webmanifest'));
    assert.equal(app.start_url, '/outbound/scanner');
    assert.equal(app.scope, '/outbound/');
    assert.equal(app.display, 'standalone');
    for (const icon of app.icons) {
        const bytes = readFileSync(dir + icon.src);
        assert.equal(bytes.readUInt32BE(0), 0x89504e47);
        assert.equal(icon.sizes, bytes.readUInt32BE(16) + 'x' + bytes.readUInt32BE(20));
    }
});
