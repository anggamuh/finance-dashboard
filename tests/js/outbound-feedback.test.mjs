import test from 'node:test';
import assert from 'node:assert/strict';
import { lightMeter } from '../../resources/js/outbound/torch.js';
import { cartoon } from '../../resources/js/outbound/cues.js';

test('torch ignores short shadows, its own illumination and transient glare', () => {
    const next = lightMeter();
    for (const value of [20, 40, 190, 50, 45]) assert.equal(next(value, false), false);
    assert.equal(next(33, false), true);
    for (const value of [30, 170, 175, 175, 176, 240, 240, 175])
        assert.equal(next(value, true), true);
    for (let i = 0; i < 4; i++) assert.equal(next(240, true), true);
    assert.equal(next(240, true), false);
    assert.equal(next(120, false), false);
});

test('short local cues are distinct, finite and leave headroom', () => {
    const success = cartoon(true), duplicate = cartoon(false);
    assert.notEqual(success.length, duplicate.length);
    for (const clip of [success, duplicate]) {
        assert.ok(clip.length <= 24000 * 0.3);
        assert.ok(clip.every(v => Number.isFinite(v) && Math.abs(v) < 1));
        assert.ok(clip.some(v => Math.abs(v) > 0.5));
        assert.ok(Math.abs(clip.at(-1)) < 0.01);
    }
});

test('a duplicate supersedes a success still decoding, then the recording is reused', async () => {
    const { prepareCue, playCue } = await import('../../resources/js/outbound/cues.js');
    const finish = [];
    const played = [];
    const ctx = {
        currentTime: 0,
        decodeAudioData: () => new Promise(resolve => { finish.push(resolve); }),
        createBuffer: () => ({ label: 'boing', copyToChannel() {} }),
        createBufferSource: () => ({
            connect() {}, stop() {}, start() { played.push(this.buffer.label); },
        }),
        createGain: () => ({ connect() {}, gain: { setTargetAtTime() {} } }),
    };
    prepareCue(ctx, true, 'data:audio/mpeg;base64,AQ==');
    prepareCue(ctx, false, 'data:audio/mpeg;base64,Ag==');
    playCue(ctx, true, 1);
    playCue(ctx, false, 1);
    finish[1]({label: 'paham'});
    finish[0]({label: 'hihu'});
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(played, ['paham']);
    playCue(ctx, true, 1);
    assert.deepEqual(played, ['paham', 'hihu']);
});
