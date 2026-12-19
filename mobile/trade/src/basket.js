// One supplier per order. Pure functions, tested in Node.
export const empty = () => ({ supplier: null, lines: {} });

/** Sets an item's quantity. Returns { basket, conflict } where conflict is true if the item is from another supplier. */
export function setQty(basket, supplier, item, qty) {
  const n = Math.max(0, Math.min(10000, Math.floor(Number(qty) || 0)));
  if (basket.supplier && basket.supplier.id !== supplier.id && Object.keys(basket.lines).length) return { basket, conflict: true };
  const lines = { ...basket.lines };
  if (n > 0) lines[item.id] = { item, qty: n }; else delete lines[item.id];
  return { basket: { supplier: Object.keys(lines).length ? { id: supplier.id, name: supplier.name } : null, lines }, conflict: false };
}

export const count = b => Object.values(b.lines).reduce((s, l) => s + l.qty, 0);
export const total = b => Object.values(b.lines).reduce((s, l) => s + l.qty * l.item.unit_pence, 0);
export const payload = (b, requestKey, note) => ({
  supplier: b.supplier && b.supplier.id, request_key: requestKey, buyer_note: note || null,
  qty: Object.fromEntries(Object.values(b.lines).map(l => [String(l.item.id), l.qty])),
});
