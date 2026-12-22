// Plain rules with no phone or network code, so they can be tested on their own (npm test).
export const r2 = n => Math.round(Number(n) * 100) / 100;
export const money = n => '£' + r2(n).toFixed(2);

/** The price a signed-out visitor and a trade customer both start from. No price set means not for sale online. */
export const priceOf = p => { const v = Number(p && p.defaultWebPrice); return v > 0 ? v : null; };
export const stockOf = p => Math.max(0, parseInt(p && p.stock, 10) || 0);

/** The account discount, worked out the way SPT's website does it. SPT's server decides the real amount at payment. */
export function discount(subtotal, user) {
  const s = r2(subtotal), type = (user && user.discountType) || 'none', v = Number(user && user.discountValue) || 0;
  if (type === 'none' || v <= 0) return 0;
  if (type === 'percentage') return r2((s * Math.min(v, 100)) / 100);
  if (type === 'fixed') return r2(Math.min(v, s));
  return 0;
}

export function totals(lines, user, fee = 0) {
  const subtotal = r2(lines.reduce((t, l) => t + (priceOf(l.product) || 0) * l.qty, 0));
  const off = discount(subtotal, user);
  return { subtotal, off, fee: r2(fee), total: r2(subtotal - off + r2(fee)) };
}

export function addLine(lines, product, qty = 1) {
  const max = stockOf(product), old = lines.find(l => l.product._id === product._id);
  const want = Math.min(max, (old ? old.qty : 0) + qty);
  if (want < 1) return lines;
  return old ? lines.map(l => (l === old ? { product, qty: want } : l)) : [...lines, { product, qty: want }];
}
export const setQty = (lines, id, qty) => lines.map(l => (l.product._id === id ? { ...l, qty: Math.max(1, Math.min(Math.max(1, stockOf(l.product)), qty)) } : l));

/**
 * Put the newest price and stock into the basket. fresh: { id: product | null (gone) | undefined (not reached) }.
 * Returns the new lines and, in plain words, what changed, so nobody pays without seeing it.
 */
export function reprice(lines, fresh) {
  const changes = [], out = [];
  for (const l of lines) {
    const p = fresh[l.product._id];
    if (p === undefined) { out.push(l); continue; }
    if (!p || p.isActive === false || !priceOf(p)) { changes.push(l.product.name + ' is no longer sold online, so it was taken out.'); continue; }
    if (stockOf(p) < 1) { changes.push(p.name + ' has just sold out, so it was taken out.'); continue; }
    if (priceOf(p) !== priceOf(l.product)) changes.push(p.name + ' is now ' + money(priceOf(p)) + ' (was ' + money(priceOf(l.product) || 0) + ').');
    if (l.qty > stockOf(p)) changes.push('Only ' + stockOf(p) + ' left of ' + p.name + '.');
    out.push({ product: p, qty: Math.min(l.qty, stockOf(p)) });
  }
  return { lines: out, changes };
}

/** A small picture instead of the full-size one. Only SPT's own picture host takes these sizes. */
export function picture(url, width) {
  if (typeof url !== 'string' || !/^https:\/\//.test(url)) return null;
  return /^https:\/\/ik\.imagekit\.io\//.test(url) ? url + (url.includes('?') ? '&' : '?') + 'tr=w-' + width + ',q-75' : url;
}

const words = s => String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
export const matches = (text, q) => { const t = words(text).replace(/ /g, ''); return words(q).split(' ').every(w => t.includes(w)); };
export const postcode = s => String(s || '').trim().toUpperCase().replace(/\s+/g, ' ');
export const okPostcode = s => /^[A-Z]{1,2}\d[A-Z\d]? ?\d[A-Z]{2}$/.test(postcode(s));
export const okEmail = s => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(s || '').trim());
export const orderTone = s => { const v = String(s || '').toLowerCase(); return v === 'delivered' ? 'ok' : v === 'cancelled' ? 'bad' : v === 'pending' ? 'warn' : 'info'; };
