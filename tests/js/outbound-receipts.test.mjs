import test from 'node:test';
import assert from 'node:assert/strict';
import { receiptBatch, stampTickets } from '../../resources/js/outbound/receipts.js';

test('unsent scans go first, old server receipts can rotate past the 30 item limit', () => {
    const pending = Array.from({length: 65}, (_, code) => ({date: '28122026', code, state: 'Antre server'}));
    const first = receiptBatch(pending, '28122026');
    assert.equal(first.length, 30);
    stampTickets(first);
    pending.push({date: '28122026', state: 'Antre', code: 65});
    const next = receiptBatch(pending, '28122026');
    assert.equal(next[0].code, 65);
    assert.ok(next.every(row => !first.includes(row)));
    assert.deepEqual(receiptBatch(pending, '27122026'), []);
});

test('reload cannot change a scan ticket and another device gets a separate ticket', () => {
    const row = {code:'SPXTEST01', state:'Antre'};
    const [ticket] = stampTickets([row]);
    assert.equal(stampTickets([JSON.parse(JSON.stringify(row))])[0], ticket);
    assert.notEqual(stampTickets([{code:row.code}])[0], ticket);
});
