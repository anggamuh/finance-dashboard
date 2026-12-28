import test from 'node:test';
import assert from 'node:assert/strict';
import { deviceQueue } from '../../resources/js/outbound/queue.js';

function storage() {
    const data = new Map();
    return {
        getItem: key => data.get(key) ?? null,
        setItem: (key, value) => data.set(key, value),
    };
}

test('offline queue survives a reload and stays scoped to the same account', () => {
    const store = storage();
    const a = deviceQueue(store, 'user1');
    const rows = a.read();
    rows.push({ code: 'SPXID12345678911A', shop: 2, date: '28122026', state: 'Antre' });
    a.write(rows);
    assert.deepEqual(deviceQueue(store, 'user1').read(), rows);
    assert.deepEqual(deviceQueue(store, 'user2').read(), []);
});

test('late sync cannot overwrite another tab’s newer scans', () => {
    const store = storage();
    const a = deviceQueue(store, 'user1');
    const b = deviceQueue(store, 'user1');
    a.read();
    a.write([{ code: 'A', state: 'Antre' }]);
    const batch = b.read();
    a.write([{ code: 'B', state: 'Antre' }, ...batch]);
    batch[0].state = 'Tersimpan';
    assert.throws(() => b.write(batch), /tab lain/);
    assert.deepEqual(b.read().map(r => r.code), ['B', 'A']);
});

test('failed local write leaves the last good snapshot intact', () => {
    const store = storage();
    const a = deviceQueue(store, 'user1');
    a.read();
    a.write(['A']);
    store.setItem = () => { throw Error('full'); };
    assert.throws(() => a.write(['B', 'A']), /full/);
    assert.equal(a.changed(), false);
    assert.deepEqual(a.read(), ['A']);
});
