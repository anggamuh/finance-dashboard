// Upload local rows first, then rotate receipt checks so a failed item never
// monopolizes the first page. A ticket survives reloads and response loss.
export function receiptBatch(pending, date) {
    return pending
        .filter((row) => row.date === date)
        .reverse()
        .sort(
            (a, b) =>
                Number(a.state !== 'Antre') - Number(b.state !== 'Antre') ||
                (a.checked || 0) - (b.checked || 0),
        )
        .slice(0, 30);
}

export function stampTickets(rows) {
    for (const row of rows) {
        row.ticket ??= globalThis.crypto.randomUUID();
        row.checked = Date.now();
    }
    return rows.map((row) => row.ticket);
}
