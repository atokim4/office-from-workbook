const pounds = new Intl.NumberFormat('en-GB', { style: 'currency', currency: 'GBP' });
const days = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const weekdays = new Intl.DateTimeFormat('en-GB', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });

export const money = (pence) => (pence == null ? '' : pounds.format(pence / 100));
export const day = (iso) => (iso ? days.format(new Date(`${iso}T00:00Z`)) : '');
export const longDay = (iso) => weekdays.format(new Date(`${iso}T00:00Z`));
export const count = (n, one, many = `${one}s`) => `${n.toLocaleString('en-GB')} ${n === 1 ? one : many}`;
export const capital = (s) => (s ? s[0].toUpperCase() + s.slice(1) : '');

export function hours(seconds) {
    if (seconds == null) return '';
    const minutes = Math.round(seconds / 60);
    return `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}`;
}

/** Set in the public demo only, where the calendar stands still. */
export const demoDay = document.querySelector('meta[name="demo-today"]')?.content;

/** The day in the UK, wherever the browser is. */
export const today = () => demoDay ?? new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/London' }).format(new Date());

export function addDays(iso, n) {
    const d = new Date(`${iso}T00:00Z`);
    d.setUTCDate(d.getUTCDate() + n);
    return d.toISOString().slice(0, 10);
}

/** "£1,200.5" to 120050. Undefined when it isn't one clear amount, null when empty. */
export function pence(text) {
    const t = String(text ?? '').trim();
    if (t === '') return null;
    const m = t.match(/^£?\s*(\d+|\d{1,3}(?:,\d{3})+)(?:\.(\d{1,2}))?$/);
    return m ? Number(m[1].replaceAll(',', '')) * 100 + Number((m[2] ?? '').padEnd(2, '0')) : undefined;
}

export const plain = (p) => (p == null ? '' : (p / 100).toFixed(2));

/** "2.5" to 2500 thousandths. */
export function thousandths(text) {
    const m = String(text ?? '').trim().match(/^(\d{1,5})(?:\.(\d{1,3}))?$/);
    return m ? Number(m[1]) * 1000 + Number((m[2] ?? '').padEnd(3, '0')) : undefined;
}

/** Same sums as app/Office/Totals.php, only to show them while typing. The server's are the ones that count. */
export function totals(lines) {
    const byRate = {};
    for (const l of lines) byRate[l.vat_rate] = (byRate[l.vat_rate] ?? 0) + Math.floor((l.quantity * l.unit_price + 500) / 1000);
    const rates = Object.entries(byRate).map(([rate, net]) => ({ rate: Number(rate), net, vat: Math.floor((net * rate + 5000) / 10000) }));
    const net = rates.reduce((s, r) => s + r.net, 0);
    const vat = rates.reduce((s, r) => s + r.vat, 0);
    return { rates, net, vat, gross: net + vat };
}
