import test from 'node:test';
import assert from 'node:assert/strict';
import {
    profileName,
    cameraRequest,
    decodeBudget,
    cameraSession,
    nativeReader,
} from '../../resources/js/outbound/camera.js';

test('Android uses Balanced by default and user preference takes priority', () => {
    assert.equal(profileName(null, 'Android vivo Y27s'), 'balanced');
    assert.equal(profileName('light', 'iPhone'), 'light');
    assert.equal(profileName(null, 'iPhone'), 'turbo');
    assert.equal(cameraRequest('light', false).height.ideal, 720);
    assert.equal(cameraRequest('balanced', false).frameRate.ideal, 30);
    assert.equal(cameraRequest('turbo', false).frameRate.ideal, 60);
    assert.equal(cameraRequest('turbo', true).frameRate.ideal, 30);
});

test('sustained load reduces decoder size and stable fast frames restore detail', () => {
    const b = decodeBudget('balanced', false);
    b.sample(200);
    assert.equal(b.limit, 1920);
    for (let i = 0; i < 4; i++) b.sample(55);
    assert.equal(b.limit, 1280);
    for (let i = 0; i < 24; i++) b.sample(10);
    assert.equal(b.limit, 1920);
});

test('native reader needs both formats and retires after a stalled detection', async () => {
    let calls = 0;
    class Detector {
        static async getSupportedFormats() {
            return ['qr_code', 'code_128'];
        }
        detect() {
            return ++calls === 1
                ? [{ rawValue: 'TEST' }]
                : new Promise(() => {});
        }
    }
    const read = nativeReader(Detector);
    await new Promise((resolve) => setImmediate(resolve));
    assert.deepEqual(await read({}), ['TEST']);
    assert.equal(await read({}), null);
    assert.equal(await read({}), null);
    assert.equal(calls, 2);
    assert.equal(await nativeReader(null)({}), null);
});

test('focus recovery is rate limited and restores continuous focus', async (t) => {
    let now = 0;
    t.mock.method(performance, 'now', () => now);
    const calls = [];
    const track = {
        getSettings: () => ({ width: 1280, height: 720, frameRate: 29.97 }),
        applyConstraints: async (c) => calls.push(c.advanced[0].focusMode),
    };
    const camera = cameraSession(
        track,
        new EventTarget(),
        { focusMode: ['continuous', 'single-shot'] },
        'balanced',
        false,
        (label) => assert.match(label, /1280×720 · 30 FPS/),
    );
    now = 1350;
    camera.sample(false, 5);
    await new Promise((r) => setTimeout(r, 500));
    now = 2100;
    camera.sample(false, 5);
    camera.close();
    now = 8000;
    camera.sample(false, 5);
    assert.deepEqual(calls, ['single-shot', 'continuous']);
});
