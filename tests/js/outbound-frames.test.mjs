import test from 'node:test';
import assert from 'node:assert/strict';
import { frameLoop } from '../../resources/js/outbound/frames.js';

test('slow decodes never overlap and cancellation prevents further reads', async () => {
    let calls = 0;
    let finish;
    const cancel = frameLoop(() => {
        calls++;
        return new Promise((resolve) => {
            finish = resolve;
        });
    }, 8);
    await new Promise((resolve) => setTimeout(resolve, 35));
    assert.equal(calls, 1);
    cancel();
    finish();
    await new Promise((resolve) => setTimeout(resolve, 35));
    assert.equal(calls, 1);
});

test('a paused multi-scan never processes the review screen', () => {
    let reads = 0;
    const cancel = frameLoop(
        () => reads++,
        64,
        () => true,
    );
    cancel();
    assert.equal(reads, 0);
});
