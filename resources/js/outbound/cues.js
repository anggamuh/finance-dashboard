// Both recordings ship inside the offline scanner bundle. Keep the synthesized
// version as a fallback for devices without an MP3 decoder.
const tau = 2 * Math.PI;
const rate = 24000;
const clips = new Map();
const loading = new Map();
let current;
let sequence = 0;

export function prepareCue(ctx, ok, url) {
    if (loading.has(ok) || clips.has(ok) || !ctx.decodeAudioData) return;
    try {
        const bytes = Uint8Array.from(atob(url.split(',')[1]), (c) =>
            c.charCodeAt(0),
        );
        const pending = ctx
            .decodeAudioData(bytes.buffer)
            .then((buffer) => clips.set(ok, buffer))
            .catch(() => {})
            .finally(() => {
                loading.delete(ok);
            });
        loading.set(ok, pending);
    } catch {
        loading.delete(ok);
    }
}

function vowel(out, start, duration, pitch, glide, formants) {
    let phase = 0,
        seed = 7;
    const filters = formants.map(([freq, width, gain]) => {
        const r = Math.exp((-Math.PI * width) / rate);
        return {
            a: 2 * r * Math.cos((tau * freq) / rate),
            b: r * r,
            gain,
            y: 0,
            z: 0,
        };
    });
    let peak = 0;
    const end = start + duration;
    for (let i = start; i < end; i++) {
        const t = (i - start) / duration;
        phase += (pitch + glide * t + 28 * Math.sin(Math.PI * t)) / rate;
        const pulse = phase >= 1 ? 1 : 0;
        phase -= pulse;
        seed = (Math.imul(1664525, seed) + 1013904223) >>> 0;
        const breath = Math.max(0, 1 - t * 4);
        const source =
            (seed / 2147483648 - 1) * breath * 0.22 + pulse * (1 - breath);
        let sample = 0;
        for (const f of filters) {
            const next = source + f.a * f.y - f.b * f.z;
            f.z = f.y;
            f.y = next;
            sample += next * f.gain;
        }
        out[i] = sample * Math.min(1, t * 14, (1 - t) * 5);
        peak = Math.max(peak, Math.abs(out[i]));
    }
    for (let i = start; i < end; i++) out[i] = Math.tanh((1.7 * out[i]) / peak);
}

export function cartoon(ok) {
    const out = new Float32Array(ok ? 6240 : 7200);
    if (ok) {
        vowel(out, 0, 2640, 340, 110, [
            [410, 105, 1],
            [2650, 200, 4],
            [3350, 250, 2],
        ]);
        vowel(out, 2760, 3480, 380, -155, [
            [340, 96, 1],
            [890, 120, 1.35],
            [2600, 250, 0.6],
        ]);
    } else {
        let phase = 0;
        for (let i = 0; i < out.length; i++) {
            const t = i / rate;
            phase +=
                (tau *
                    (155 +
                        710 * Math.exp(-24 * t) +
                        110 * Math.sin(90 * t) * Math.exp(-9 * t))) /
                rate;
            out[i] =
                Math.min(1, t * 400, (0.3 - t) * 45) *
                Math.exp(-6 * t) *
                (0.55 * Math.sin(phase) +
                    0.3 * Math.sin(2 * phase) +
                    0.15 * Math.sin(4 * phase));
        }
    }
    return out;
}

export function cacheSound(id, clip) {
    if (clip) clips.set(id, clip);
    else clips.delete(id);
}

export function loadSound(ctx, id, read) {
    if (clips.has(id) || loading.has(id)) return;
    const pending = read()
        .then((bytes) => ctx.decodeAudioData(bytes))
        .then((buffer) => clips.set(id, buffer))
        .catch(() => {})
        .finally(() => loading.delete(id));
    loading.set(id, pending);
}

export function stopCue() {
    sequence++;
    if (!current) return;
    const now = current.ctx.currentTime;
    current.gain.gain.setTargetAtTime(0, now, 0.002);
    current.src.stop(now + 0.01);
    current = null;
}

export function playCue(ctx, ok, volume, key = ok) {
    const request = ++sequence;
    if (loading.has(key)) {
        loading.get(key).then(() => {
            if (request === sequence) playCue(ctx, ok, volume, key);
        });
        return true;
    }
    try {
        if (!clips.has(key)) {
            const samples = cartoon(
                key === true || (key !== false && key !== 'boing' && ok),
            );
            const clip = ctx.createBuffer(1, samples.length, rate);
            clip.copyToChannel(samples, 0);
            clips.set(key, clip);
        }
        const src = ctx.createBufferSource();
        src.buffer = clips.get(key);
        const gain = ctx.createGain();
        gain.gain.value = volume;
        src.connect(gain);
        gain.connect(ctx.destination);
        const now = ctx.currentTime;
        if (current) {
            current.gain.gain.setTargetAtTime(0, now, 0.002);
            current.src.stop(now + 0.01);
        }
        current = { src, gain, ctx };
        src.onended = () => {
            if (current?.src === src) current = null;
        };
        src.start(now);
        return true;
    } catch {
        current = null;
        return false;
    }
}
