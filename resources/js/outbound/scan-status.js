// Never use a partial code match, queue order, or a store alone to decide
// which scan a delayed sound or message belongs to.
export function currentScan(row, latest, day, shop) {
    return (
        !!latest &&
        latest.date === day &&
        latest.shop === shop &&
        row.date === day &&
        row.shop === shop &&
        row.ticket === latest.ticket &&
        !!row.ticket &&
        row.code === latest.code
    );
}

export function duplicateSource(rows, stores, day, code, names) {
    const row = rows.find((r) => r.date === day && r.code === code);
    const shop = stores?.findIndex((store) => store.scan.includes(code)) ?? -1;
    if (shop >= 0) return 'Data bersama · ' + names[shop];
    if (!row) return '';
    return 'HP ini · ' + names[row.shop] + ' · ' + row.time + ' · ' + row.state;
}

// A single frame can catch a neighbour's parcel during a camera sweep.
// Never hold new labels. Require a repeat only for shared duplicate warnings.
export function confirmShared() {
    let previous = '',
        at = 0;
    return (code, shared, now) => {
        const repeat = previous === code && now - at <= 650;
        previous = shared ? code : '';
        at = now;
        return !shared || repeat;
    };
}
