import { batchCodes } from './warehouse.js';
import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader';
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url';
import { BrowserMultiFormatReader } from '@zxing/browser';
prepareZXingModule({ overrides: { locateFile: () => wasmUrl } });
export function selectCode(values, spx) {
    const codes = batchCodes(values, spx);
    const preferred = codes.filter((code) => code.startsWith('SPXID'));
    if (preferred.length) return preferred.length === 1 ? preferred[0] : '';
    return codes.length === 1 ? codes[0] : '';
}
export async function decode(frame, spx) {
    const hits = await readBarcodes(frame, {
        formats: spx ? ['QRCode', 'Code128'] : [],
        tryHarder: true,
        tryInvert: false,
        maxNumberOfSymbols: 5,
    });
    return selectCode(
        hits.map((h) => h.text),
        spx,
    );
}
export function scan(video, spx, onCode) {
    const canvas = document.createElement('canvas'),
        g = canvas.getContext('2d', { willReadFrequently: true });
    let timer,
        halt = false,
        last = '',
        seen = 0,
        tick = 0,
        legacy;
    async function run() {
        if (halt) return;
        const ratio = video.clientWidth / video.clientHeight || 1,
            w = Math.round(
                Math.min(video.videoWidth, video.videoHeight * ratio),
            ),
            h = Math.round(
                Math.min(video.videoHeight, video.videoWidth / ratio),
            );
        if (w && h) {
            const full = tick++ % 3 === 0;
            const height = full ? h : Math.min(h, Math.round(w * 0.54)),
                scale = Math.min(1, (full ? 1280 : 1800) / Math.max(w, height));
            canvas.width = Math.round(w * scale);
            canvas.height = Math.round(height * scale);
            g.drawImage(
                video,
                (video.videoWidth - w) / 2,
                (video.videoHeight - height) / 2,
                w,
                height,
                0,
                0,
                canvas.width,
                canvas.height,
            );
            let code = '';
            try {
                if (!legacy)
                    code = await decode(
                        g.getImageData(0, 0, canvas.width, canvas.height),
                        spx,
                    );
            } catch {
                legacy = new BrowserMultiFormatReader();
            }
            if (legacy) {
                try {
                    code = selectCode(
                        [legacy.decodeFromCanvas(canvas).getText()],
                        spx,
                    );
                } catch {}
            }
            if (!halt && code) {
                const now = performance.now();
                if (code !== last || now - seen > 950) onCode(code);
                seen = now;
                last = code;
            }
        }
        if (!halt) timer = setTimeout(run, 85);
    }
    run();
    return () => {
        halt = true;
        clearTimeout(timer);
    };
}

// One deliberate capture. Crop to the same visible area as object-fit: cover.
export async function captureBatch(video, spx) {
    const ratio = video.clientWidth / video.clientHeight;
    const width = Math.round(
        Math.min(video.videoWidth, video.videoHeight * ratio),
    );
    const height = Math.round(
        Math.min(video.videoHeight, video.videoWidth / ratio),
    );
    if (!width || !height) throw Error('Camera not ready');
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const g = canvas.getContext('2d');
    g.drawImage(
        video,
        (video.videoWidth - width) / 2,
        (video.videoHeight - height) / 2,
        width,
        height,
        0,
        0,
        width,
        height,
    );
    const hits = await readBarcodes(g.getImageData(0, 0, width, height), {
        formats: spx ? ['QRCode', 'Code128'] : [],
        tryHarder: true,
        tryRotate: true,
        maxNumberOfSymbols: 30,
    });
    return batchCodes(
        hits.map((hit) => hit.text),
        spx,
    );
}
