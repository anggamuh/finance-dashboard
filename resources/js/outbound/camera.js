const profiles = {
    light: { name: 'Ringan', width: 1280, fps: 24, period: 42, sweep: 100 },
    balanced: { name: 'Balanced', width: 1920, fps: 30, period: 32, sweep: 70 },
    turbo: { name: 'Turbo', width: 1920, fps: 60, period: 16, sweep: 64 },
};

export function profileName(choice, agent) {
    return Object.hasOwn(profiles, choice)
        ? choice
        : /Android/i.test(agent)
          ? 'balanced'
          : 'turbo';
}

export function cameraRequest(mode, multi) {
    const { width, fps } = profiles[mode];
    return {
        facingMode: { ideal: 'environment' },
        frameRate: { ideal: multi ? Math.min(30, fps) : fps },
        width: { ideal: width },
        height: { ideal: (width * 9) / 16 },
    };
}

// Scale decoder input, not the sensor stream. Renegotiating a video track in
// the middle of a burst can interrupt focus and reset the torch.
export function decodeBudget(mode, multi) {
    const profile = profiles[mode];
    const period = multi ? profile.sweep : profile.period;
    let compact = mode === 'light',
        slow = 0,
        fast = 0;
    return {
        period,
        get limit() {
            return compact ? 1280 : 1920;
        },
        sample(ms) {
            if (mode !== 'balanced') return;
            slow = ms > period * 1.2 ? slow + 1 : Math.max(0, slow - 1);
            fast = ms < period * 0.65 ? fast + 1 : 0;
            if (slow >= 4 || fast >= 24) {
                compact = slow >= 4;
                slow = fast = 0;
            }
        },
    };
}

export function cameraSession(track, video, cap, mode, multi, status) {
    const budget = decodeBudget(mode, multi);
    let closed = false,
        focusing = false,
        restore;
    let lastHit = performance.now(),
        lastFocus = -Infinity;
    let refocus =
        cap.focusMode?.includes('single-shot') &&
        cap.focusMode.includes('continuous');
    function label() {
        if (closed) return;
        const settings = track.getSettings?.() || {};
        const width = settings.width || video.videoWidth;
        const height = settings.height || video.videoHeight;
        status(
            [
                profiles[mode].name,
                width && height ? width + '×' + height : '',
                settings.frameRate
                    ? Math.round(settings.frameRate) + ' FPS'
                    : '',
                mode === 'balanced' && budget.limit === 1280
                    ? 'Baca ringan'
                    : '',
            ]
                .filter(Boolean)
                .join(' · '),
        );
    }
    label();
    video.addEventListener('resize', label);
    return {
        budget,
        sample(found, ms) {
            if (closed) return;
            const limit = budget.limit;
            budget.sample(ms);
            if (limit !== budget.limit) label();
            const now = performance.now();
            if (found) lastHit = now;
            if (
                !refocus ||
                focusing ||
                now - lastHit < 1300 ||
                now - lastFocus < 5000
            )
                return;
            lastFocus = now;
            focusing = true;
            const focus = (focusMode) =>
                track.applyConstraints({ advanced: [{ focusMode }] });
            focus('single-shot')
                .then(() => {
                    if (closed) return;
                    restore = setTimeout(() => {
                        if (closed) return;
                        focus('continuous')
                            .catch(() => {
                                refocus = false;
                            })
                            .finally(() => {
                                focusing = false;
                            });
                    }, 450);
                })
                .catch(() => {
                    refocus = false;
                    focusing = false;
                });
        },
        close() {
            closed = true;
            clearTimeout(restore);
            video.removeEventListener('resize', label);
        },
    };
}

// Use the platform detector on the quick SPX pass only. Never wait on
// initialization, and retire a stalled detector for this camera session.
export function nativeReader(Detector) {
    let detector;
    if (Detector?.getSupportedFormats) {
        Promise.resolve()
            .then(() => Detector.getSupportedFormats())
            .then((formats) => {
                const required = ['qr_code', 'code_128'];
                if (required.every((f) => formats.includes(f)))
                    detector = new Detector({ formats: required });
            })
            .catch(() => {});
    }
    return async (canvas) => {
        if (!detector) return null;
        let timeout;
        try {
            const results = await Promise.race([
                detector.detect(canvas),
                new Promise((resolve) => {
                    timeout = setTimeout(() => resolve(null), 40);
                }),
            ]);
            if (!results) detector = null;
            return (
                results
                    ?.map((r) => r.rawValue)
                    .filter((v) => typeof v === 'string') || null
            );
        } catch {
            detector = null;
            return null;
        } finally {
            clearTimeout(timeout);
        }
    };
}
