// Sums and checks the trade screens share. Money is whole pennies. The server works everything out again before it saves.
export const say = (m, sign = '£') => (m < 0 ? '-' : '') + sign + (Math.abs(m) / 100).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const plain = p => (p === null || p === undefined ? '' : (p / 100).toFixed(2));
// Empty is null: nothing typed. NaN: not a price.
export function pence(s) { s = String(s ?? '').replace(/[£,\s]/g, ''); if (s === '') return null; const m = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(s); return m ? Number(m[1]) * 100 + Number(((m[2] || '') + '00').slice(0, 2)) : NaN; }
export const count = (n, w) => n + ' ' + w + (n === 1 ? '' : 's');

// Prices typed in another currency, to the nearest penny, the way pos/app/Services/Phones/Currency.php does it.
export function currency(code, rate, sign) {
  const m = /^(\d{1,5})(?:\.(\d{1,6}))?$/.exec(String(rate || '').replace(/[,\s]/g, '')), n = m ? Number(m[1]) * 1000000 + Number(((m[2] || '') + '000000').slice(0, 6)) : 0, r = n >= 1000 ? BigInt(n) : 0n;
  const two = BigInt(2), mil = BigInt(1000000), none = v => !code || v === null || Number.isNaN(v);
  return { ok: !code || r > 0, gbp: v => (none(v) ? v : r ? Number((two * BigInt(v) * mil + r) / (two * r)) : NaN), own: v => (none(v) ? v : Number((BigInt(v) * r + BigInt(500000)) / mil)), money: v => say(v, code ? sign : '£') };
}

// What a sale comes to in pounds: every line, less the discount, plus the extra charge.
export function due(lines, cur, { disc, kind, charge }) {
  const goods = lines.reduce((t, l) => t + (cur.gbp(l.p) || 0) * l.q, 0), d = String(disc || '').trim();
  const off = !d ? 0 : kind === 'percent' ? (/^\d{1,2}(\.\d{1,2})?$/.test(d) ? Math.floor((goods * Math.round(Number(d) * 100) + 5000) / 10000) : NaN) : cur.gbp(pence(d));
  const add = cur.gbp(pence(charge));
  return { goods, off, add: add || 0, all: goods - off + (add === null ? 0 : add) };
}

export function luhn(s) { if (!/^\d{15}$/.test(s)) return false; let t = 0; for (let i = 0; i < 15; i++) { const d = Number(s[i]) * (i % 2 ? 2 : 1); t += d > 9 ? d - 9 : d; } return t % 10 === 0; }
export const codes = text => [...new Set(String(text).toUpperCase().split(/[\s,;]+/).map(s => s.replace(/-/g, '')).filter(Boolean))];

// A phone's box carries several barcodes side by side: two IMEIs, a serial number, the shop barcode, the eSIM number. The camera reports each on
// its own, so what it sees in one moment is put together first. One IMEI: take it. More than one: the person says which. Anything that can't be
// a phone is left alone, unless the job also takes accessories by barcode.
export function choose(seen, { accessories, any } = {}) {
  const all = [...new Set(seen.map(s => String(s).toUpperCase().replace(/[\s-]/g, '')))];
  const imei = all.filter(luhn);
  if (imei.length) return imei;
  if (any) return all.filter(s => s.length < 60).slice(0, 1); // a repair ticket's own barcode
  const serial = all.filter(s => /^[A-Z0-9]{8,14}$/.test(s) && /[A-Z]/.test(s) && /\d/.test(s));
  if (serial.length) return serial;
  return accessories ? all.filter(s => /^\d{8,14}$/.test(s)) : [];
}

const at = d => new Date(d + 'T12:00:00Z');
export const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/London', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
export const addDays = (d, n) => { const x = at(d); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); };
const M = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
export const day = d => (d ? (d === today() ? 'Today' : `${Number(d.slice(8, 10))} ${M[Number(d.slice(5, 7)) - 1]} ${d.slice(0, 4)}`) : '');
export const month = d => `${M[Number(d.slice(5, 7)) - 1]} ${d.slice(0, 4)}`;
// The days of a month in weeks that start on Monday; blanks before the first.
export function weeks(d) {
  const first = at(d.slice(0, 7) + '-01'), blank = (first.getUTCDay() + 6) % 7, last = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();
  const cells = [...Array(blank).fill(null), ...Array.from({ length: last }, (_, i) => d.slice(0, 8) + String(i + 1).padStart(2, '0'))], out = [];
  for (let i = 0; i < cells.length; i += 7) out.push([...cells.slice(i, i + 7), ...Array(7).fill(null)].slice(0, 7));
  return out;
}

// Lines on a sale put together by model, for one price each.
export function groups(lines) { const out = []; lines.forEach(l => { const g = out.find(x => x.name === l.name); if (g) g.lines.push(l); else out.push({ name: l.name, lines: [l] }); }); return out.map(g => ({ ...g, q: g.lines.reduce((t, l) => t + l.q, 0), p: g.lines.every(l => l.p === g.lines[0].p) ? g.lines[0].p : null, sum: g.lines.reduce((t, l) => t + (l.p || 0) * l.q, 0) })); }

// Putting one found item on a sale. Returns [new lines, why not]. A price already typed for a model is used for the next phone of that model.
export function put(lines, r, cur, max) {
  const there = lines.find(l => (r.s ? l.s === r.s : !l.s && l.i === r.i));
  if (there) return r.s ? [lines, r.s + ' is already on this sale.'] : [lines.map(l => (l === there ? { ...l, q: Math.min(l.max, l.q + 1) } : l)), null];
  if (lines.length >= max) return [lines, `One sale can hold up to ${max} lines.`];
  const same = lines.find(l => l.name === r.name && l.typed);
  return [[...lines, { s: r.s || null, i: r.i, name: r.name, detail: r.detail || '', info: r.info || '', b: r.p, own: !!same, typed: !!same, p: same ? same.p : cur.own(r.p), q: 1, cost: r.cost ?? null, tax: r.tax, max: r.max || 1, wait: r.wait }], null];
}
