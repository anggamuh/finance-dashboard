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

// Use the complete camera view. The overlay and video share the same contain fit.
export function sweep(video, spx, shouldPause, onFrame, onFailure) {
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    let stopped = false,
        timer,
        tick = 0,
        failures = 0;
    async function run() {
        if (stopped) return;
        const w = video.videoWidth,
            h = video.videoHeight;
        if (w && h && video.readyState >= 2 && !shouldPause()) {
            // Alternate faster previews with full detail for small barcodes.
            const scale = Math.min(
                1,
                (tick++ % 3 === 0 ? 1920 : 1280) / Math.max(w, h),
            );
            const width = Math.round(w * scale),
                height = Math.round(h * scale);
            try {
                if (canvas.width !== width || canvas.height !== height) {
                    canvas.width = width;
                    canvas.height = height;
                }
                ctx.drawImage(video, 0, 0, width, height);
                const hits = await readBarcodes(
                    ctx.getImageData(0, 0, width, height),
                    {
                        formats: spx ? ['QRCode', 'Code128'] : [],
                        tryHarder: true,
                        tryRotate: true,
                        maxNumberOfSymbols: 30,
                    },
                );
                failures = 0;
                if (!stopped && !shouldPause()) {
                    const codes = batchCodes(
                        hits.map((hit) => hit.text),
                        spx,
                    );
                    const marks = hits.flatMap(({ text, position }) => {
                        const code = text.trim().toUpperCase();
                        if (!codes.includes(code) || !position) return [];
                        const points = [
                            position.topLeft,
                            position.topRight,
                            position.bottomRight,
                            position.bottomLeft,
                        ];
                        return [
                            {
                                code,
                                points: points
                                    .map((p) => [p.x, p.y].join(','))
                                    .join(' '),
                            },
                        ];
                    });
                    onFrame({ width, height, codes, marks });
                }
            } catch {
                if (!stopped && ++failures === 3) onFailure();
            }
        }
        if (!stopped) timer = setTimeout(run, failures ? 800 : 125);
    }
    run();
    return () => {
        stopped = true;
        clearTimeout(timer);
    };
}
