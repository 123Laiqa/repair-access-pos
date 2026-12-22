import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const R = await import('data:text/javascript,' + encodeURIComponent(readFileSync(new URL('../src/rules.js', import.meta.url), 'utf8')));
const p = (id, price, stock, more) => ({ _id: id, name: 'Screen ' + id, defaultWebPrice: price, stock, isActive: true, ...more });

test('totals and account discounts match SPT\'s website rule', () => {
  const l = [{ product: p('a', 66, 5), qty: 2 }, { product: p('b', 10.55, 5), qty: 1 }];
  assert.deepEqual(R.totals(l, null, 7), { subtotal: 142.55, off: 0, fee: 7, total: 149.55 });
  assert.equal(R.totals(l, { discountType: 'percentage', discountValue: 10 }, 7).total, 135.29);
  assert.equal(R.totals(l, { discountType: 'fixed', discountValue: 500 }, 7).total, 7);
  assert.equal(R.discount(100, { discountType: 'percentage', discountValue: -5 }), 0);
});
test('the basket never goes over the stock', () => {
  const a = p('a', 5, 3);
  assert.equal(R.addLine([], a, 9)[0].qty, 3);
  assert.equal(R.addLine(R.addLine([], a, 2), a, 2)[0].qty, 3);
  assert.deepEqual(R.addLine([], p('x', 5, 0)), []);
  assert.equal(R.setQty(R.addLine([], a, 2), 'a', 0)[0].qty, 1);
});
test('new prices and stock are shown before paying', () => {
  const l = ['a', 'b', 'c', 'd', 'e'].map(i => ({ product: p(i, 10, 9), qty: 4 }));
  const r = R.reprice(l, { a: p('a', 12, 9), b: p('b', 10, 2), c: null, d: p('d', 10, 0) });
  assert.deepEqual(r.lines.map(x => [x.product._id, x.product.defaultWebPrice, x.qty]), [['a', 12, 4], ['b', 10, 2], ['e', 10, 4]]);
  assert.equal(r.changes.length, 4);
  assert.match(r.changes[0], /£12\.00 \(was £10\.00\)/);
});
test('no price means not for sale; small pictures only from SPT\'s picture host', () => {
  assert.equal(R.priceOf(p('a', 0, 1)), null);
  assert.equal(R.picture('https://ik.imagekit.io/x/a.png', 92), 'https://ik.imagekit.io/x/a.png?tr=w-92,q-75');
  assert.equal(R.picture('https://other.example/a.png', 92), 'https://other.example/a.png');
  assert.equal(R.picture('javascript:x', 92), null);
});
test('search and postcode', () => {
  assert.ok(R.matches('iPhone 14 Pro Max', '14 promax')); assert.ok(!R.matches('iPhone 14', '14 pro'));
  assert.ok(R.okPostcode('m1 1ae')); assert.ok(R.okPostcode('EC1A1BB')); assert.ok(!R.okPostcode('12345'));
});
