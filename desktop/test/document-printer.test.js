'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { registerDocumentPrinter } = require('../src/document-printer');

function fixture() {
  const origin = 'https://fixture.test';
  const f = {
    pair: { origin, shop_id: 1, branch_id: 2, device_id: 3 },
    scope: { shop: 1, branch: 2, device: 3, user: 4, manage: true },
    names: ['Roll', 'Office', 'Backup'], jobs: [], tests: [], routes: new Map(), choices: []
  };
  const frame = { url: origin + '/pos/sales/7' };
  const wc = {
    mainFrame: frame, isLoadingMainFrame: () => false,
    session: { fetch: async (url, options) => {
      assert.equal(url, frame.url);
      assert.equal(options.headers['X-Till-Printer'], String(f.pair.device_id));
      return { ok: !f.denied, json: async () => ({ ...f.scope }) };
    } },
    getPrintersAsync: async () => f.names.map(name => ({ name })),
    print(options, cb) { f.jobs.push(options); cb(!f.fail); }
  };
  f.event = { sender: wc, senderFrame: frame };
  registerDocumentPrinter({
    ipcMain: { handle(channel, fn) {
      assert.equal(channel, 'device:document');
      f.run = (format, ...actions) => { f.choices.push(...actions); return fn(f.event, format); };
    } },
    win: { webContents: wc }, pairing: () => f.pair,
    dialog: { showMessageBox: async (_win, { buttons }) => {
      f.onDialog?.();
      const response = buttons.indexOf(f.choices.shift());
      assert.ok(response >= 0);
      return { response };
    } },
    read: key => f.routes.get(key), save: (key, value) => f.routes.set(key, value),
    testPage: options => f.tests.push(options)
  });
  return f;
}

test('explicit test, separate destinations, reassignment, clear, A4 report', async () => {
  const f = fixture();
  assert.equal(await f.run('80', 'Choose printer', 'Test page'), 'sent');
  assert.equal(f.tests[0].deviceName, 'Roll');
  assert.equal(f.routes.size, 0);
  assert.equal(await f.run('80', 'Choose printer', 'Save'), 'saved');
  assert.equal(await f.run('a4', 'Choose printer', 'Save'), 'saved');
  assert.equal(f.jobs.length, 0);
  assert.equal(await f.run('80', 'Print'), 'sent');
  assert.equal(await f.run('a4', 'Print'), 'sent');
  assert.equal(await f.run('80', 'Choose printer', 'Next', 'Save'), 'saved');
  assert.equal(await f.run('80', 'Print'), 'sent');
  f.event.senderFrame.url = f.pair.origin + '/pos/financial/cash/8/report';
  assert.equal(await f.run('80'), 'unavailable');
  assert.equal(await f.run('a4', 'Print'), 'sent');
  assert.deepEqual(f.jobs.map(j => [j.deviceName, j.pageSize]), [
    ['Roll', undefined], ['Office', 'A4'], ['Backup', undefined], ['Office', 'A4']
  ]);
  assert.equal(await f.run('a4', 'Clear assignment'), 'cleared');
  f.scope.manage = false;
  assert.equal(await f.run('a4'), 'unavailable');
});

test('cashier, tenant and terminal isolation, revoked scope and role change during confirmation', async () => {
  const f = fixture();
  await f.run('80', 'Choose printer', 'Save');
  f.scope.manage = false;
  assert.equal(await f.run('80', 'Print'), 'sent');
  f.pair.shop_id = 10;
  assert.equal(await f.run('80'), 'failed');
  f.scope.shop = 10;
  assert.equal(await f.run('80'), 'unavailable');
  f.pair.shop_id = f.scope.shop = 1;
  f.pair.device_id = f.scope.device = 9;
  assert.equal(await f.run('80'), 'unavailable');
  f.scope.manage = true;
  f.onDialog = () => { f.scope.manage = false; };
  assert.equal(await f.run('80', 'Choose printer', 'Save'), 'unavailable');
  assert.equal(f.routes.size, 1);
  f.denied = true;
  assert.equal(await f.run('a4'), 'failed');
  f.event.senderFrame.url = 'https://other.test/pos/sales/7';
  assert.equal(await f.run('80'), 'unavailable');
  assert.equal(f.jobs.length, 1);
});

test('missing printer, cancel, failure and manual retry without duplicate sends', async () => {
  const f = fixture();
  await f.run('80', 'Choose printer', 'Save');
  f.scope.manage = false;
  f.names = [];
  assert.equal(await f.run('80'), 'unavailable');
  f.names = ['Roll'];
  assert.equal(await f.run('80', 'Cancel'), 'cancelled');
  assert.equal(f.jobs.length, 0);
  f.fail = true;
  const pending = f.run('80', 'Print');
  assert.equal(await f.run('80'), 'busy');
  assert.equal(await pending, 'failed');
  assert.equal(f.jobs.length, 1);
  f.fail = false;
  assert.equal(await f.run('80', 'Print'), 'sent');
  assert.equal(f.jobs.length, 2);
  f.onDialog = () => { f.names = []; };
  assert.equal(await f.run('80', 'Print'), 'unavailable');
  assert.equal(f.jobs.length, 2);
});

test('mobile browser without preload keeps native print and desktop uses the requested receipt layout', async () => {
  const script = file => fs.readFileSync(path.join(__dirname, '../../pos/resources/views/ra/operations/partials',
    file + '.blade.php'), 'utf8').split('<script>')[1].split('</script>')[0];
  const btn = { dataset: { format: '80' } };
  const panel = { hidden: true, querySelector: () => btn, querySelectorAll: () => [btn] };
  const layouts = [], calls = [];
  const context = vm.createContext({
    window: { print: () => calls.push('dialog') },
    document: { getElementById: id => id === 'document-printer' ? panel : {},
      documentElement: { classList: { remove() {}, add: value => layouts.push(value) } } }
  });
  vm.runInContext(script('retail_document_print'), context);
  vm.runInContext(script('document_printer'), context);
  assert.equal(panel.hidden, true);
  context.raPrintReceipt('80');
  context.raPrintReceipt('a4');
  context.window.raTill = { printDocument: async format => { calls.push(format); return 'sent'; } };
  vm.runInContext(script('document_printer'), context);
  assert.equal(panel.hidden, false);
  await btn.onclick();
  assert.deepEqual(layouts, ['ra-print-80', 'ra-print-a4', 'ra-print-80']);
  assert.deepEqual(calls, ['dialog', 'dialog', '80']);
});

test('POS preload passes only format through to the registered handler', async () => {
  const f = fixture();
  const world = {};
  const electron = {
    contextBridge: { exposeInMainWorld: (key, value) => { world[key] = value; } },
    ipcRenderer: { invoke(channel, ...args) {
      assert.equal(channel, 'device:document');
      assert.deepEqual(args, ['80']);
      return f.run(...args, 'Choose printer', 'Save');
    } }
  };
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../preload.js'), 'utf8'), {
    location: { protocol: 'https:' }, require: name => name === 'electron' && electron
  });
  assert.equal(world.till, undefined);
  assert.equal(world.raTill.printers, undefined);
  assert.equal(await world.raTill.printDocument('80', 'untrusted queue'), 'saved');
  assert.equal([...f.routes.values()][0]['80'], 'Roll');
  assert.equal(await f.run('80', 'Print'), 'sent');
  f.event.senderFrame = { url: f.event.senderFrame.url };
  assert.equal(await f.run('80'), 'unavailable');
});
