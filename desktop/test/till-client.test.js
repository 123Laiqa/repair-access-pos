'use strict';
// Unit tests for the till client with a fake server. Run: node test/till-client.test.js
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const crypto = require('crypto');
const { TillClient } = require('../src/till-client');

const SALT = 'ab'.repeat(16), ITER = 1000;
const ROSTER = [{ user_id: 5, name: 'Sam Cashier', role: 'cashier', salt: SALT, iterations: ITER, version: 1,
  verifier: crypto.pbkdf2Sync('482916', Buffer.from(SALT, 'hex'), ITER, 32, 'sha256').toString('hex') }];
function fakeServer() {
  const s = { status: 200, posted: new Map(), clock: new Date('2026-12-09T10:00:00Z'), calls: [] };
  s.fetch = async (url, opt) => {
    s.calls.push(url);
    const reply = (status, json) => ({ status, json: async () => json });
    if (s.status !== 200) return reply(s.status, { error: s.status === 423 ? 'locked' : 'revoked' });
    if (url.endsWith('/session')) return reply(200, { offline_until: new Date(s.clock.getTime() + 12 * 3600e3).toISOString(), staff: s.roster || ROSTER });
    if (url.endsWith('/catalogue')) return reply(200, { products: [{ id: 1, name: 'Case', price_pence: 1200, offline_sellable: true }, { id: 2, name: 'Phone', price_pence: 20000, offline_sellable: false }] });
    if (url.endsWith('/sync')) {
      const results = JSON.parse(opt.body).records.map(r => {
        const replayed = s.posted.has(r.client_uuid); s.posted.set(r.client_uuid, r);
        return { client_uuid: r.client_uuid, status: 'posted', replayed };
      });
      return reply(200, { results, session: { offline_until: new Date(s.clock.getTime() + 12 * 3600e3).toISOString(), staff: s.roster || ROSTER } });
    }
    return reply(404, {});
  };
  return s;
}
function client(server, dir, key) {
  return new TillClient({ baseUrl: 'http://pos.test', storeDir: dir, key, fetch: server.fetch, now: () => server.clock });
}
const tmp = () => fs.mkdtempSync(path.join(os.tmpdir(), 'till-'));

test('records offline work only inside the window and keeps it encrypted across restarts', async () => {
  const s = fakeServer(), dir = tmp(), key = crypto.randomBytes(32);
  const c = client(s, dir, key); c.state.token = 'radev_' + 'a'.repeat(48);
  await c.checkIn(); await c.refreshCatalogue(); await c.signIn(5, '482916');
  const id = c.queueCashSale(5, [{ productId: 1, quantity: 2 }], 3000);
  assert.throws(() => c.queueCashSale(5, [{ productId: 2, quantity: 1 }]), /cannot be sold offline/);
  const raw = fs.readFileSync(path.join(dir, 'till-state.bin'));
  assert.ok(!raw.toString('utf8').includes(id), 'state file is encrypted');
  const again = client(s, dir, key); // restart
  assert.strictEqual(again.state.outbox.length, 1);
  assert.throws(() => client(s, dir, crypto.randomBytes(32)), 'another key cannot read it');
  s.clock = new Date(s.clock.getTime() + 13 * 3600e3);
  assert.strictEqual(again.canWorkOffline(), false);
  assert.throws(() => again.queueRepair(5, {}), /offline window has ended/);
});

test('sync sends in order, keeps unanswered records and never duplicates on retry', async () => {
  const s = fakeServer(), c = client(s, tmp(), crypto.randomBytes(32)); c.state.token = 'radev_' + 'a'.repeat(48);
  await c.checkIn(); await c.refreshCatalogue(); await c.signIn(5, '482916');
  c.queueCashSale(5, [{ productId: 1, quantity: 1 }], null);
  c.queueRepair(5, { device_brand: 'B', device_model: 'M', fault: 'F', quote_pence: 100, customer: { name: 'N', phone: 'P' } });
  s.status = 503; // server unreachable: everything stays queued
  assert.strictEqual((await c.sync()).held, 2);
  s.status = 200;
  const r = await c.sync();
  assert.deepStrictEqual(r.results.map(x => x.status), ['posted', 'posted']);
  assert.strictEqual(c.status().pending, 0);
  assert.strictEqual(s.posted.size, 2);
});

test('a lock or removal stops the till and holds its queue', async () => {
  const s = fakeServer(), c = client(s, tmp(), crypto.randomBytes(32)); c.state.token = 'radev_' + 'a'.repeat(48);
  await c.checkIn(); await c.refreshCatalogue(); await c.signIn(5, '482916');
  c.queueCashSale(5, [{ productId: 1, quantity: 1 }], null);
  s.status = 423;
  const r = await c.sync();
  assert.strictEqual(r.stopped, 'locked');
  assert.strictEqual(c.status().pending, 1, 'queued work is held, not replayed into a locked shop');
  assert.strictEqual(c.canWorkOffline(), false);
  s.status = 401;
  await c.checkIn();
  assert.strictEqual(c.state.token, null, 'a removed till forgets its credential');
});

test('offline PIN sign-in: right PIN, wrong PIN lockout, idle sign-out and staff check', async () => {
  const s = fakeServer(), c = client(s, tmp(), crypto.randomBytes(32)); c.state.token = 'radev_' + 'a'.repeat(48);
  await c.checkIn(); await c.refreshCatalogue();
  s.status = 503; // offline from here on
  assert.throws(() => c.queueCashSale(5, [{ productId: 1, quantity: 1 }], null), /Sign in with your till PIN/);
  await assert.rejects(c.signIn(9, '482916'), /not set a till PIN/);
  for (let i = 0; i < 4; i++) await assert.rejects(c.signIn(5, '000001'), /not correct/);
  await assert.rejects(c.signIn(5, '000001'), /not correct/); // fifth wrong try locks
  await assert.rejects(c.signIn(5, '482916'), /Too many wrong PINs/);
  s.clock = new Date(s.clock.getTime() + 16 * 60e3);
  const who = await c.signIn(5, '482916');
  assert.strictEqual(who.name, 'Sam Cashier');
  assert.throws(() => c.queueCashSale(6, [{ productId: 1, quantity: 1 }], null), /person signed in/);
  assert.throws(() => c.queueCashSale(5, [{ productId: 1, quantity: 2 }], 1000), /less than the total/);
  c.queueCashSale(5, [{ productId: 1, quantity: 2 }], 3000);
  assert.strictEqual(c.state.outbox[0].payload.staff_user_id, 5);
  s.clock = new Date(s.clock.getTime() + 11 * 60e3); // idle
  assert.strictEqual(c.current(), null);
  assert.throws(() => c.queueRepair(5, { device_model: 'M', fault: 'F', customer: { name: 'N', phone: 'P' } }), /Sign in/);
  // Ten wrong PINs in total stop PIN sign-in until the next check-in.
  c.state.pinFails = {}; c.state.pinFailsTotal = 9;
  await assert.rejects(c.signIn(5, '000001'), /not correct/);
  await assert.rejects(c.signIn(5, '482916'), /Reconnect/);
  s.status = 200; await c.checkIn();
  await c.signIn(5, '482916');
  // A cleared PIN drops off at the next check-in and signs the person out.
  s.roster = []; await c.checkIn();
  assert.strictEqual(c.current(), null);
  await assert.rejects(c.signIn(5, '482916'), /not set a till PIN/);
});
