// Only metadata and selections are kept in Vue. Audio stays in this browser,
// outside localStorage so it cannot fill the scan log's storage allowance.
export function soundStore(user) {
    let database;
    async function run(write, action) {
        database ??= new Promise((resolve, reject) => {
            const open = indexedDB.open('outbound-sounds-' + user, 1);
            open.onupgradeneeded = () => open.result.createObjectStore('clips');
            open.onsuccess = () => resolve(open.result);
            open.onerror = () => reject(open.error);
        });
        const db = await database;
        return new Promise((resolve, reject) => {
            const tx = db.transaction(
                'clips',
                write ? 'readwrite' : 'readonly',
            );
            const req = action(tx.objectStore('clips'));
            tx.oncomplete = () => resolve(req.result);
            tx.onabort = () => reject(tx.error);
        });
    }
    return {
        list: async () =>
            (await run(false, (s) => s.getAll())).map(({ id, name }) => ({
                id,
                name,
            })),
        load: async (id) =>
            (await run(false, (s) => s.get(id))).file.arrayBuffer(),
        save: (id, file) =>
            run(true, (s) => s.add({ id, name: file.name, file }, id)),
        remove: (id) => run(true, (s) => s.delete(id)),
    };
}

export function soundChoice(cfg, key) {
    return (
        cfg[key] ??
        (cfg.meme === false
            ? 'beep'
            : key === 'successSound'
              ? 'hihu'
              : 'paham')
    );
}

export async function validateSound(ctx, file) {
    if (!file.size || file.size > 1024 * 1024)
        throw Error('Pilih file audio maksimal 1 MB.');
    let buffer;
    try {
        buffer = await ctx.decodeAudioData(await file.arrayBuffer());
    } catch {
        throw Error('Audio tidak bisa dibaca. Coba MP3 atau WAV.');
    }
    if (!(buffer.duration > 0 && buffer.duration <= 5))
        throw Error('Durasi suara maksimal 5 detik.');
    return buffer;
}
