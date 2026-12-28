import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader';
import {
    sharpenBars,
    detailStrength,
} from '../../resources/js/outbound/clarity.js';

test('zero strength leaves the fast path untouched and detail retries cycle', () => {
    assert.deepEqual([2, 5, 8, 11].map(detailStrength), [3, 6, 0, 3]);
    const image = { width: 3, height: 3, data: new Uint8ClampedArray(36) };
    image.data[17] = 70;
    const original = image.data.slice();
    assert.equal(sharpenBars(image, 0), image);
    assert.deepEqual(image.data, original);
});

test('ZXing recovers the exact number from a defocused Code 128', async () => {
    const wasmBinary = readFileSync(
        new URL(import.meta.resolve('zxing-wasm/reader/zxing_reader.wasm')),
    );
    prepareZXingModule({ overrides: { wasmBinary } });
    // Alternating bar and space widths for the synthetic SPX label below.
    const runs =
        '2112142131133131213311212313111123131232211131413121311131231411222121412312121141311113233211222331112';
    const stripe = [...runs].flatMap((n, i) =>
        Array(4 * Number(n)).fill(i % 2 ? 255 : 0),
    );
    const width = stripe.length + 96,
        height = 80;
    const row = new Uint8ClampedArray(width * 4);
    for (let x = 0; x < width; x++) {
        let sum = 0,
            total = 0;
        for (let offset = -12; offset <= 12; offset++) {
            const weight = Math.exp(-(offset ** 2) / (2 * 2.7 ** 2));
            sum += weight * (stripe[x - 48 + offset] ?? 255);
            total += weight;
        }
        row.set([sum / total, sum / total, sum / total, 255], x * 4);
    }
    const data = new Uint8ClampedArray(row.length * height);
    for (let y = 0; y < height; y++) data.set(row, y * row.length);
    const image = { data, width, height };
    const options = { formats: ['QRCode', 'Code128'], tryHarder: true };
    assert.equal((await readBarcodes(image, options)).length, 0);
    const hits = await readBarcodes(
        sharpenBars(image, detailStrength(2)),
        options,
    );
    assert.deepEqual(
        hits.map((hit) => hit.text),
        ['SPXID12345678911A'],
    );
});
