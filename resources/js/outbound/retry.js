// Retry only explicit rejections before processing. A lost response may have
// committed a write, so never replay ambiguous failures in this loop.
export async function sendWhenFree(
    send,
    waiting,
    sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms)),
) {
    try {
        for (let attempt = 0; ; attempt++) {
            const response = await send();
            const limited = response.status === 429;
            if (!limited && response.status !== 409) return response;
            if (!limited) {
                const reason = await response
                    .clone()
                    .json()
                    .catch(() => null);
                if (
                    reason?.code !== 'sync_busy' &&
                    reason?.error !== 'Sedang sinkronisasi. Coba lagi sebentar.'
                )
                    return response;
            }
            if (attempt >= 10) return response;
            const minimum =
                Number(response.headers.get('Retry-After')) ||
                (limited ? 15 : 1);
            const delay = Math.max(
                minimum * 1000,
                Math.min(5000, 750 * 2 ** attempt),
            );
            waiting(
                limited
                    ? 'Batas permintaan tercapai. Mencoba lagi otomatis.'
                    : 'Menunggu giliran sinkronisasi…',
            );
            await sleep(delay + Math.floor(Math.random() * 850));
        }
    } finally {
        waiting('');
    }
}
