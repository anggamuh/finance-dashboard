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
