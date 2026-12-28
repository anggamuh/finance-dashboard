import test from 'node:test';
import assert from 'node:assert/strict';
import { frameLoop, scanPass } from '../../resources/js/outbound/frames.js';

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

test('burst starts at the guide and misses trigger wide and detail passes', () => {
    assert.deepEqual(
        [0, 1, 2, 3, 4, 5, 0].map(scanPass),
        [0, 2, 1, 0, 2, 1, 0],
    );
});
