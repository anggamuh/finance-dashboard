import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader';
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url';
import { BrowserMultiFormatReader } from '@zxing/browser';
prepareZXingModule({ overrides: { locateFile: () => wasmUrl } });
export function selectCode(values, spx) {
    const codes = [...new Set(values.map((x) => x.trim().toUpperCase()))];
    const preferred = codes.filter((x) => /^SPXID[0-9]{9,16}[A-Z0-9]$/.test(x));
    if (preferred.length) return preferred.length === 1 ? preferred[0] : '';
    const valid = codes.filter(
        (x) =>
            /^[A-Z0-9][A-Z0-9._-]{4,59}$/.test(x) &&
            !/^\d{6}[A-Z0-9]{8}$/.test(x) &&
            !x.startsWith('SPXID'),
    );
    return !spx && valid.length === 1 ? valid[0] : '';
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
