import test from 'node:test';
import assert from 'node:assert/strict';
import {
    currentScan,
    duplicateSource,
    confirmShared,
} from '../../resources/js/outbound/scan-status.js';

const day = '30122026';
const latest = {
    ticket: 'phone-b',
    code: 'SPXTEST00012',
    shop: 0,
    date: day,
    time: '12.00',
    state: 'Antre',
};
test('late results cannot replace a different label, ticket, day or shop', () => {
    assert.ok(currentScan({ ...latest }, latest, day, 0));
    for (const changed of [
        { ticket: 'phone-a' },
        { ticket: null },
        { code: 'SPXTEST0001' },
        { shop: 1 },
        { date: '29122026' },
    ]) {
        assert.equal(
            currentScan({ ...latest, ...changed }, latest, day, 0),
            false,
        );
    }
    assert.equal(currentScan(latest, null, day, 0), false);
    assert.equal(currentScan(latest, latest, day, 1), false);
});
test('shared scan and local queue require exact labels, exports never block', () => {
    const stores = [{ scan: ['SPXTEST0001'], online: [latest.code] }];
    const source = (rows, code) =>
        duplicateSource(rows, stores, day, code, ['SS']);
    assert.equal(source([], latest.code), '');
    assert.equal(source([{ ...latest, date: '29122026' }], latest.code), '');
    assert.match(source([latest], latest.code), /HP ini · SS · 12.00 · Antre/);
    assert.match(source([], 'SPXTEST0001'), /Data bersama · SS/);
});
test('a passing shared label neither triggers an alarm nor delays the next new label', () => {
    const read = confirmShared();
    assert.equal(read('A', true, 0), false);
    assert.equal(read('B', false, 40), true);
    assert.equal(read('A', true, 100), false);
    assert.equal(read('A', true, 900), false);
    assert.equal(read('A', true, 950), true);
});
