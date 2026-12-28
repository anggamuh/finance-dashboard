// The existing report uses a fixed date, store label and numeric fields.
// Quoted labels may contain commas. Never use a missing row as a zero.
export function dailyCounts(csv, month) {
    const days = new Map();
    for (const line of csv.split(/\r?\n/).slice(1)) {
        const row = /^(\d{4}-\d{2}-\d{2}),(?:"(?:[^"]|"")*"|[^,]*),(\d+),/.exec(
            line,
        );
        if (!row || row[1].slice(0, 7) !== month) continue;
        const day = row[1].slice(8);
        days.set(day, (days.get(day) || 0) + Number(row[2]));
    }
    return Array.from(days, ([day, count]) => ({ day, count }));
}

export function suggestStore(stores, code, selected) {
    const hits = [];
    stores?.forEach(({ online }, index) => {
        if (online.includes(code)) hits.push(index);
    });
    return hits.length === 1 && hits[0] !== selected ? hits[0] : null;
}

export function batchCodes(values, spx) {
    const unique = new Set(values.map((value) => value.trim().toUpperCase()));
    return [...unique].filter((code) => {
        if (code.startsWith('SPXID'))
            return /^SPXID[0-9]{9,16}[A-Z0-9]$/.test(code);
        return (
            !spx &&
            /^[A-Z0-9][A-Z0-9._-]{4,59}$/.test(code) &&
            !/^\d{6}[A-Z0-9]{8}$/.test(code)
        );
    });
}

// A read, a retry confirmed as duplicate, or a scan on another phone must not
// announce a milestone. Count only additions acknowledged in this response.
export function milestones(stores, items, results, interval) {
    const reached = [];
    if (![10, 25, 50, 100].includes(interval)) return reached;
    stores.forEach(({ scan }, shop) => {
        const added = items.filter(
            (item, i) => item.shop === shop && results[i] === 'ok',
        ).length;
        const total = new Set(scan).size;
        for (let n = Math.max(1, total - added + 1); n <= total; n++) {
            if (n % interval === 0) reached.push({ shop, count: n });
        }
    });
    return reached;
}

// A label still under the camera after saving must not reopen the next group.
export function collectFrame(batch, codes, ignored) {
    const seen = new Set([...batch, ...ignored]);
    const fresh = [];
    for (const code of codes) {
        if (seen.has(code)) continue;
        if (batch.length + fresh.length >= 30) break;
        fresh.push(code);
        seen.add(code);
    }
    return fresh;
}
