// Three dark samples to turn on. Learn how bright the torch itself makes
// this scene so it doesn't immediately switch itself back off.
export function lightMeter() {
    let dark = 0,
        bright = 0,
        lit = 0,
        baseline = 0;
    return (level, on) => {
        if (!on) {
            lit = bright = baseline = 0;
            dark = level < 82 ? dark + 1 : 0;
            return dark >= 3;
        }
        dark = 0;
        if (++lit <= 3) {
            baseline = level;
            return true;
        }
        baseline = Math.min(baseline, level);
        bright = level > Math.max(160, baseline + 42) ? bright + 1 : 0;
        return bright < 5;
    };
}

export function watchTorch(video, isOn, switchLight, paused) {
    const meter = lightMeter();
    const canvas = document.createElement('canvas');
    canvas.width = 24;
    canvas.height = 18;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    let busy = false;
    const timer = setInterval(async () => {
        if (busy || paused() || video.readyState < 2) return;
        busy = true;
        try {
            const w = video.videoWidth,
                h = video.videoHeight;
            ctx.drawImage(
                video,
                w / 6,
                h / 6,
                (w * 2) / 3,
                (h * 2) / 3,
                0,
                0,
                24,
                18,
            );
            const pixels = ctx.getImageData(0, 0, 24, 18).data;
            let total = 0;
            for (let i = 0; i < pixels.length; i += 4)
                total +=
                    (pixels[i] * 3 + pixels[i + 1] * 6 + pixels[i + 2]) / 10;
            const on = isOn();
            const next = meter(total / (24 * 18), on);
            if (next !== on) await switchLight(next);
        } catch {
            clearInterval(timer);
        } finally {
            busy = false;
        }
    }, 500);
    return () => clearInterval(timer);
}
