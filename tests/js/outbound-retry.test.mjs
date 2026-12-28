import test from 'node:test';
import assert from 'node:assert/strict';
import { sendWhenFree } from '../../resources/js/outbound/retry.js';

test('device waits for its turn and honors the rate limit', async () => {
    const replies = [
        Response.json({code:'sync_busy'}, {status:409}),
        new Response(null, {status:429, headers:{'Retry-After':'12'}}),
        Response.json({ok:true}),
    ];
    const waits = [], messages = [];
    const result = await sendWhenFree(() => replies.shift(), m => messages.push(m), ms => waits.push(ms));
    assert.equal(result.status, 200);
    assert.equal(waits.length, 2);
    assert.ok(waits[0] >= 1000 && waits[0] < 1850);
    assert.ok(waits[1] >= 12000);
    assert.equal(messages.at(-1), '');
});

test('no immediate replay for unknown conflicts, validation or ambiguous network failures', async () => {
    for (const status of [409, 422, 500]) {
        const response = Response.json({error:'other'}, {status});
        assert.equal(await sendWhenFree(() => response, () => {}, assert.fail), response);
    }
    await assert.rejects(sendWhenFree(() => {throw Error('lost')}, () => {}, assert.fail), /lost/);
});
