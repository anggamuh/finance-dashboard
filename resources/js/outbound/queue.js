// Keep a snapshot so an old tab or a late sync response cannot blindly replace
// a newer queue. Do not acknowledge a write until localStorage accepts it.
export function deviceQueue(storage, key) {
    let snapshot;
    return {
        read() {
            snapshot = storage.getItem(key);
            return JSON.parse(snapshot || '[]');
        },
        changed() {
            return storage.getItem(key) !== snapshot;
        },
        write(rows) {
            const next = JSON.stringify(rows);
            if (this.changed()) {
                throw Error('Antrean berubah di tab lain. Periksa riwayat dan ulangi scan.');
            }
            if (next === snapshot) return;
            storage.setItem(key, next);
            snapshot = next;
        },
    };
}
