import test from 'node:test';
import assert from 'node:assert/strict';
import {
    dailyCounts,
    suggestStore,
} from '../../resources/js/outbound/warehouse.js';

test('sum per date, including zero days without inventing missing dates', () => {
    const rows = [
        'Tanggal,Toko,Scan,Online',
        '2026-11-30,SS,2,0',
        '2026-12-01,SS,4,8',
        '2026-12-01,"MR SHOPEE",6,6',
        '2026-12-03,SS,0,1',
    ];
    assert.deepEqual(dailyCounts(rows.join('\r\n'), '2026-12'), [
        { day: '01', count: 10 },
        { day: '03', count: 0 },
    ]);
});

test('suggest only one unambiguous alternative after a store export', () => {
    const stores = [{ online: ['SS1', 'BOTH'] }, { online: ['MR2', 'BOTH'] }];
    assert.equal(suggestStore(undefined, 'SS1', 1), null);
    assert.equal(suggestStore(stores, 'SS1', 0), null);
    assert.equal(suggestStore(stores, 'BOTH', 0), null);
    assert.equal(suggestStore(stores, 'OTHER', 0), null);
    assert.equal(suggestStore(stores, 'MR2', 0), 1);
    assert.equal(suggestStore(stores, 'SS1', 1), 0);
});

import {
    batchCodes,
    milestones,
} from '../../resources/js/outbound/warehouse.js';

test('SPX groups a QR and a barcode for one parcel, excluding order IDs', () => {
    const codes = [
        'spxid12345678901A',
        ' SPXID12345678901A ',
        '261228ABCD1234',
        'SPXID12345678902B',
        'JNE930044',
        'https://example.org',
    ];
    assert.deepEqual(batchCodes(codes, true), [
        'SPXID12345678901A',
        'SPXID12345678902B',
    ]);
    assert.deepEqual(batchCodes(codes, false), [
        'SPXID12345678901A',
        'SPXID12345678902B',
        'JNE930044',
    ]);
});

test('only confirmed local additions announce thresholds per store', () => {
    const stores = [
        { scan: Array.from({ length: 51 }, (_, n) => String(n)) },
        { scan: Array.from({ length: 50 }, (_, n) => String(n)) },
    ];
    const items = [{ shop: 0 }, { shop: 1 }, { shop: 0 }];
    assert.deepEqual(milestones(stores, items, ['ok', 'exists', 'ok'], 50), [
        { shop: 0, count: 50 },
    ]);
    assert.deepEqual(
        milestones(stores, items, ['ok', 'other', 'exists'], 50),
        [],
    );
    assert.deepEqual(milestones(stores, [], [], 50), []);
    assert.deepEqual(
        milestones(
            stores,
            Array(22).fill({ shop: 0 }),
            Array(22).fill('ok'),
            10,
        ).map((r) => r.count),
        [30, 40, 50],
    );
});

import { collectFrame } from '../../resources/js/outbound/warehouse.js';

test('sweep retains previous codes, skips repeats and caps each review at 30', () => {
    const previous = ['A', 'B'];
    assert.deepEqual(collectFrame(previous, ['B', 'C', 'C', 'D'], ['D']), [
        'C',
    ]);
    assert.deepEqual(previous, ['A', 'B']);
    assert.deepEqual(
        collectFrame(
            Array.from({ length: 29 }, (_, n) => String(n)),
            ['X', 'Y'],
            [],
        ),
        ['X'],
    );
});
