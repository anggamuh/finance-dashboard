import { confirmShared } from './scan-status.js';
import { nativeReader } from './camera.js';
import { sharpenBars, detailStrength } from './clarity.js';
import decoderUrl from './barcode-worker.js?worker&url';
import { frameLoop, scanPass } from './frames.js';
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
// One worker per camera session. Retain the current canvas for a synchronous
// retry when the host blocks worker scripts or a device cannot start one.
function createReader() {
    let worker,
        resolveRead,
        timeout,
        closed = false;
    function finish(hits) {
        clearTimeout(timeout);
        resolveRead?.(hits);
        resolveRead = null;
    }
    function fallback() {
        worker?.terminate();
        worker = null;
        finish(null);
    }
    try {
        if (navigator.onLine === false) throw Error();
        worker = new Worker(decoderUrl, {
            type: 'module',
        });
        worker.onmessage = ({ data }) =>
            data === null ? fallback() : finish(data);
        worker.onerror = fallback;
    } catch {
        fallback();
    }
    return {
        async read(ctx, options, strength = 0) {
            const pixels = () =>
                ctx.getImageData(0, 0, ctx.canvas.width, ctx.canvas.height);
            if (worker) {
                const image = pixels();
                const hits = await new Promise((resolve) => {
                    resolveRead = resolve;
                    timeout = setTimeout(fallback, 4000);
                    try {
                        worker.postMessage({ image, options, strength }, [
                            image.data.buffer,
                        ]);
                    } catch {
                        fallback();
                    }
                });
                if (hits) return hits;
            }
            if (closed) return [];
            return readBarcodes(sharpenBars(pixels(), strength), options);
        },
        close() {
            closed = true;
            fallback();
        },
    };
}

function surface() {
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    return (width, height) => {
        if (canvas.width !== width) canvas.width = width;
        if (canvas.height !== height) canvas.height = height;
        return ctx;
    };
}
export function scan(video, spx, onCode, camera, shared = () => false) {
    const confirmed = confirmShared();
    const native = nativeReader(spx ? globalThis.BarcodeDetector : null);
    const reader = createReader(),
        center = surface(),
        fine = surface(),
        wide = surface();
    let halt = false,
        last = '',
        seen = 0,
        misses = 0,
        legacy;
    const cancel = frameLoop(async () => {
        if (video.readyState < 2) return;
        const start = performance.now();
        const ratio = video.clientWidth / video.clientHeight || 1,
            w = Math.round(
                Math.min(video.videoWidth, video.videoHeight * ratio),
            ),
            h = Math.round(
                Math.min(video.videoHeight, video.videoWidth / ratio),
            );
        if (w && h) {
            // Stay on the guide during a burst. Escalate only when it misses.
            const pass = scanPass(misses);
            const full = pass === 2;
            const height = full
                ? h
                : Math.min(h, Math.round(w * (pass === 0 ? 0.4 : 0.54)));
            const scale = Math.min(
                1,
                (camera.budget.limit === 1280
                    ? pass === 0
                        ? 800
                        : full
                          ? 960
                          : 1280
                    : pass === 0
                      ? 1024
                      : full
                        ? 1280
                        : 1800) / Math.max(w, height),
            );
            const g = (full ? wide : pass === 0 ? center : fine)(
                Math.round(w * scale),
                Math.round(height * scale),
            );
            const canvas = g.canvas;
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
            const values = pass === 0 && spx ? await native(canvas) : null;
            if (halt) return;
            let code = values ? selectCode(values, spx) : '';
            try {
                if (!legacy && !code) {
                    const hits = await reader.read(
                        g,
                        {
                            formats: spx ? ['QRCode', 'Code128'] : [],
                            tryHarder: pass !== 0,
                            tryInvert: false,
                            maxNumberOfSymbols: 5,
                        },
                        pass === 1 ? detailStrength(misses) : 0,
                    );
                    code = selectCode(
                        hits.map((hit) => hit.text),
                        spx,
                    );
                }
            } catch {
                legacy = new BrowserMultiFormatReader();
            }
            if (legacy && !code) {
                try {
                    code = selectCode(
                        [legacy.decodeFromCanvas(canvas).getText()],
                        spx,
                    );
                } catch {}
            }
            camera.sample(!!code, performance.now() - start);
            misses = code ? 0 : misses + 1;
            if (!halt && code) {
                const now = performance.now();
                if (code !== last || now - seen > 950) {
                    if (!confirmed(code, shared(code), now)) return;
                    onCode(code);
                }
                seen = now;
                last = code;
            }
        }
    }, camera.budget.period);
    return () => {
        halt = true;
        cancel();
        reader.close();
    };
}

// Use the complete camera view. The overlay and video share the same contain fit.
export function sweep(video, spx, shouldPause, onFrame, onFailure, camera) {
    const reader = createReader(),
        fast = surface(),
        detail = surface();
    let stopped = false,
        tick = 0,
        failures = 0,
        retryAt = 0;
    const cancel = frameLoop(
        async () => {
            const w = video.videoWidth,
                h = video.videoHeight;
            if (w && h && video.readyState >= 2 && !shouldPause()) {
                // Alternate faster previews with full detail for small barcodes.
                const start = performance.now();
                const high = tick++ % 3 === 0;
                const scale = Math.min(
                    1,
                    (high
                        ? camera.budget.limit
                        : camera.budget.limit === 1280
                          ? 960
                          : 1280) / Math.max(w, h),
                );
                const width = Math.round(w * scale),
                    height = Math.round(h * scale);
                try {
                    const ctx = (high ? detail : fast)(width, height);
                    ctx.drawImage(video, 0, 0, width, height);
                    const hits = await reader.read(
                        ctx,
                        {
                            formats: spx ? ['QRCode', 'Code128'] : [],
                            tryHarder: high,
                            tryRotate: true,
                            maxNumberOfSymbols: 30,
                        },
                        high && tick % 6 === 4 ? 3 : 0,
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
                        camera.sample(
                            codes.length > 0,
                            performance.now() - start,
                        );
                        onFrame({ width, height, codes, marks });
                    }
                } catch {
                    retryAt = performance.now() + 800;
                    if (!stopped && ++failures === 3) onFailure();
                }
            }
        },
        camera.budget.period,
        () => shouldPause() || performance.now() < retryAt,
    );
    return () => {
        stopped = true;
        cancel();
        reader.close();
    };
}
