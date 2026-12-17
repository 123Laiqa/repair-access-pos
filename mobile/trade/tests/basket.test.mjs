import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
const src = readFileSync(new URL('../src/basket.js', import.meta.url), 'utf8');
const b = await import('data:text/javascript,' + encodeURIComponent(src));
const A = { id: 1, name: 'Supplier A' }, B = { id: 2, name: 'Supplier B' };
const screen = { id: 10, unit_pence: 3000 }, cable = { id: 11, unit_pence: 250 }, phone = { id: 20, unit_pence: 18000 };

test('a basket holds one supplier only', () => {
  let { basket } = b.setQty(b.empty(), A, screen, 2);
  ({ basket } = b.setQty(basket, A, cable, 4));
  assert.equal(b.count(basket), 6);
  assert.equal(b.total(basket), 7000);
  const r = b.setQty(basket, B, phone, 1);
  assert.equal(r.conflict, true);
  assert.equal(r.basket, basket);
});

test('emptying the basket frees it for another supplier, and quantities are clamped', () => {
  let { basket } = b.setQty(b.empty(), A, screen, 2.7);
  assert.equal(basket.lines[10].qty, 2);
  ({ basket } = b.setQty(basket, A, screen, 0));
  assert.equal(basket.supplier, null);
  ({ basket } = b.setQty(basket, B, phone, 999999));
  assert.equal(basket.lines[20].qty, 10000);
  assert.deepEqual(b.payload(basket, 'k'.repeat(32), ''), { supplier: 2, request_key: 'k'.repeat(32), buyer_note: null, qty: { 20: 10000 } });
});
