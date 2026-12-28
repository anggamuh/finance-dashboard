// Limit start-to-start time, not the delay after decoding. A slow device
// skips intermediate frames and never queues additional image buffers.
export function frameLoop(read, minPeriod, paused = () => false) {
    let stopped = false;
    let timer;
    async function run() {
        if (stopped) return;
        if (paused()) {
            timer = setTimeout(run, 100);
            return;
        }
        const start = performance.now();
        try {
            await read();
        } finally {
            if (!stopped) {
                const remaining = minPeriod - (performance.now() - start);
                timer = setTimeout(run, Math.max(0, remaining));
            }
        }
    }
    run();
    return () => {
        stopped = true;
        clearTimeout(timer);
    };
}

// Fast centre, full preview, detailed centre. After a hit restart at the guide.
export function scanPass(misses) {
    return [0, 2, 1][misses % 3];
}
