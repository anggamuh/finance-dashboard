import test from 'node:test';
import assert from 'node:assert/strict';
import { soundChoice, validateSound } from '../../resources/js/outbound/sounds.js';

test('success and duplicate selections are independent and respect old preferences', () => {
    const cfg = {};
    assert.equal(soundChoice(cfg, 'successSound'), 'hihu');
    assert.equal(soundChoice(cfg, 'duplicateSound'), 'paham');
    cfg.meme = false;
    cfg.duplicateSound = 'file-123';
    assert.equal(soundChoice(cfg, 'successSound'), 'beep');
    assert.equal(soundChoice(cfg, 'duplicateSound'), 'file-123');
    cfg.successSound = 'boing';
    assert.equal(soundChoice(cfg, 'successSound'), 'boing');
    assert.equal(soundChoice(cfg, 'duplicateSound'), 'file-123');
});

test('files must be small, decodable and no longer than five seconds', async () => {
    const file = new Blob(['sample']);
    const decoder = duration => ({ decodeAudioData: async () => ({duration}) });
    await assert.rejects(validateSound(null, {size: 1048577}), /1 MB/);
    await assert.rejects(validateSound(null, file), /MP3/);
    await assert.rejects(validateSound(decoder(5.1), file), /5 detik/);
    assert.equal((await validateSound(decoder(5), file)).duration, 5);
});
