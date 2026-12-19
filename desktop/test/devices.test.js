'use strict';
// Unit tests for till printers and the cash drawer. Run: node test/devices.test.js
const test = require('node:test');
const assert = require('node:assert');
const d = require('../src/devices');

test('drawer pulse is ESC p on pin 2 or 5', () => {
  assert.deepStrictEqual([...d.drawerBytes()], [0x1b, 0x70, 0, 25, 250]);
  assert.deepStrictEqual([...d.drawerBytes(5)], [0x1b, 0x70, 1, 25, 250]);
});

test('raw printing command per platform, and printer names cannot break out of the command', () => {
  const [cmd, args] = d.rawCommand('darwin', 'Star TSP100', '/tmp/x.bin');
  assert.strictEqual(cmd, 'lp');
  assert.deepStrictEqual(args, ['-d', 'Star TSP100', '-o', 'raw', '/tmp/x.bin']);
  const [w, wargs] = d.rawCommand('win32', 'EPSON TM-T20III Receipt', 'C:\\Temp\\x.bin');
  assert.strictEqual(w, 'powershell.exe');
  assert.match(wargs.at(-1), /\[RaRaw\]::Send\('EPSON TM-T20III Receipt', \[System\.IO\.File\]::ReadAllBytes\('C:\\Temp\\x\.bin'\)\)/);
  assert.match(wargs.at(-1), /pDatatype = "RAW"/);
  for (const bad of ["x'; Remove-Item", 'a"b', 'a$b', 'a`b', 'line\nbreak', '']) assert.throws(() => d.rawCommand('win32', bad, 'f'));
});

test('after a sale the till prints and opens the drawer only as set, and only for cash', () => {
  const on = { enabled: true, receiptPrinter: 'Receipt', autoReceipt: true, autoDrawer: true };
  assert.deepStrictEqual(d.afterSale(on, { receipt_path: '/pos/sales/42', cash: true }).map(s => s.action), ['printUrl', 'drawer']);
  assert.deepStrictEqual(d.afterSale(on, { receipt_path: '/pos/sales/42', cash: false }).map(s => s.action), ['printUrl']);
  assert.deepStrictEqual(d.afterSale(on, { receipt_path: 'https://elsewhere.example/x', cash: false }), []);
  assert.deepStrictEqual(d.afterSale({ ...on, enabled: false }, { receipt_path: '/pos/sales/42', cash: true }), []);
  assert.deepStrictEqual(d.afterSale({ ...on, receiptPrinter: '' }, { receipt_path: '/pos/sales/42', cash: true }), []);
  assert.deepStrictEqual(d.afterSale(undefined, { cash: true }), []);
});
