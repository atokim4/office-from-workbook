/** Turns the open rows of an import into questions: rows that ask the same thing are answered once. */
export function questions(rows) {
    const groups = new Map();
    const waits = new Map();
    for (const row of rows) {
        if (row.status !== 'needs_you') continue;
        for (const ask of row.asks) {
            const into = ask.key.startsWith('wait|') ? waits : groups;
            const g = into.get(ask.key) ?? { key: ask.key, why: ask.why, options: Object.entries(ask.options ?? {}), typed: ask.key.startsWith('cell|'), rows: [] };
            // Two reasons can share one key when both are only about this row.
            if (!g.rows.includes(row)) g.rows.push(row);
            else if (!g.why.includes(ask.why)) g.why += `; ${ask.why}`;
            into.set(ask.key, g);
        }
    }
    const order = (g) => (g.options.length ? 0 : g.typed ? 1 : 2);
    return {
        open: [...groups.values()].sort((a, b) => order(a) - order(b) || b.rows.length - a.rows.length),
        waiting: [...waits.values()],
    };
}

/** "row:Client list!2:1" is how a merged row names its target. */
export function target(ref) {
    const m = ref?.match(/^row:(.*)!(\d+):\d+$/s);
    return m ? `${m[1]} row ${m[2]}` : ref?.startsWith('db:') ? 'a record already in the app' : '';
}

/** The cell a "cell|Sheet!B4" question is about. */
export const cellOf = (key) => key.match(/!([A-Z]+\d+)$/)?.[1];
