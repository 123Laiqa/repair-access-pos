// Run with: node --test test/   (no phone or printer needed)
import test from 'node:test';
import assert from 'node:assert/strict';
import { receipt, repairTicket, zplLabel, tsplLabel, money } from '../src/escpos.js';

test('receipt starts with initialise and code page 858, prints the pound sign as 0x9C and ends with a cut', () => {
  const b = receipt({ shop: 'Sample Repairs', lines: [{ name: 'Screen protector', qty: 2, total_pence: 1000 }], total_pence: 1000,
    paid: [{ method: 'Cash', pence: 2000 }], change_pence: 1000, ref: 'Sale 42' });
  assert.deepEqual([...b.slice(0, 5)], [0x1b, 0x40, 0x1b, 0x74, 19]);
  assert.ok(b.includes(0x9c));
  assert.deepEqual([...b.slice(-4)], [0x1d, 0x56, 0x42, 0]);
  const ascii = String.fromCharCode(...b.filter(x => x >= 0x20 && x < 0x7f));
  assert.match(ascii, /2 x Screen protector/);
  assert.match(ascii, /TOTAL\s+10\.00/);
  assert.match(ascii, /Change\s+10\.00/);
});

test('lines fit the paper width and the drawer kick is optional', () => {
  const long = 'A very long product name that will not fit on a small receipt';
  const b = receipt({ shop: 'S', lines: [{ name: long, qty: 1, total_pence: 99999 }], total_pence: 99999 }, { width: 32, drawer: true });
  const row = String.fromCharCode(...b).split('\n').find(r => r.startsWith('A very long'));
  assert.equal(row.length, 32, row);
  assert.match(row, /\x9c999\.99$/);
  assert.ok([...b].join(',').includes([0x1b, 0x70, 0, 25, 250].join(',')));
  assert.ok(!receipt({ shop: 'S', total_pence: 0 }).join(',').includes([0x1b, 0x70].join(',')));
});

test('repair ticket shows the job and never opens the drawer', () => {
  const b = repairTicket({ shop: 'S', ref: 'RA-R12', device: 'Apple iPhone 13', fault: 'Cracked screen', customer: 'Sam' }, { drawer: true });
  const ascii = String.fromCharCode(...b);
  assert.match(ascii, /RA-R12/); assert.match(ascii, /Fault: Cracked screen/);
  assert.ok(!b.join(',').includes([0x1b, 0x70].join(',')));
});

test('labels in ZPL and TSPL carry the name, price and barcode, and strip control characters', () => {
  const z = zplLabel({ name: 'Case ^XZ~', price_pence: 1299, barcode: '5012345678900' }, { copies: 3 });
  assert.match(z, /^\^XA/); assert.match(z, /\^XZ$/); assert.match(z, /\^BCN,70,Y,N,N\^FD5012345678900/); assert.match(z, /\^PQ3/);
  assert.equal((z.match(/\^XZ/g) || []).length, 1);
  const t = tsplLabel({ name: 'Case, "blue"', price_pence: 1299, sku: 'CASE-1' });
  assert.match(t, /BARCODE 16,84,"128",60,1,0,2,2,"CASE-1"/); assert.match(t, /GBP 12\.99/); assert.match(t, /PRINT 1,1\r\n$/);
  assert.equal(money(5), '£0.05');
});
