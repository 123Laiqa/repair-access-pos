'use strict';

// Runs with Node's own test runner (no packages needed): `npm test` or `node --test test/*.test.js`.
const test = require('node:test');
const assert = require('node:assert/strict');
const app = require('../index');

class ZError extends Error { constructor(message, code, status) { super(message); this.code = code; this.status = status; } }

/** A stand-in for Zapier's z object: applies the app's middleware and answers from a table of fake responses. */
const fakeZ = (answers) => {
  const sent = [];
  const z = {
    errors: { Error: ZError },
    request: async (req) => {
      let r = { method: 'GET', headers: {}, ...req };
      for (const mw of app.beforeRequest) r = mw(r, z, bundle);
      sent.push(r);
      const key = `${r.method} ${r.url}`;
      const a = answers[key] || { status: 404, data: { error: 'Not found' } };
      let res = { status: a.status || 200, data: a.data };
      for (const mw of app.afterResponse) res = mw(res, z, bundle);
      return res;
    },
  };
  return { z, sent };
};
let bundle;
const auth = { pos_url: 'https://pos.fixphones.co.uk/', api_key: 'ra122_' + 'a'.repeat(48) };
const API = 'https://pos.fixphones.co.uk/api/zapier/v1';

test('the definition has the four triggers, one action and one search', () => {
  assert.deepEqual(Object.keys(app.triggers), ['new_customer', 'new_repair', 'repair_status_changed', 'sale_completed']);
  assert.deepEqual(Object.keys(app.creates), ['create_customer']);
  assert.deepEqual(Object.keys(app.searches), ['find_repair']);
  for (const t of Object.values(app.triggers)) {
    assert.equal(t.operation.type, 'hook');
    assert.ok(t.operation.sample.id && t.operation.sample.data);
  }
});

test('connection test sends the key to the shop\'s own POS', async () => {
  bundle = { authData: auth };
  const { z, sent } = fakeZ({ [`GET ${API}/me`]: { data: { shop: 'Fix Phones', customer_details: false } } });
  assert.deepEqual(await app.authentication.test(z, bundle), { shop: 'Fix Phones', customer_details: false });
  assert.equal(sent[0].headers.Authorization, `Bearer ${auth.api_key}`);
  assert.equal(app.authentication.connectionLabel, '{{shop}}');
});

test('a POS address that is not plain https is refused before anything is sent', async () => {
  for (const pos_url of ['http://pos.fixphones.co.uk', 'https://pos.fixphones.co.uk/other', 'https://user:pw@pos.fixphones.co.uk', 'nonsense']) {
    bundle = { authData: { ...auth, pos_url } };
    const { z, sent } = fakeZ({});
    await assert.rejects(app.authentication.test(z, bundle), /https:\/\//);
    assert.equal(sent.length, 0);
  }
});

test('switching a Zap on and off adds and removes its hook', async () => {
  bundle = { authData: auth, targetUrl: 'https://hooks.zapier.com/hooks/standard/1/abc/', subscribeData: { id: '77' } };
  const { z, sent } = fakeZ({ [`POST ${API}/hooks`]: { status: 201, data: { id: '77' } }, [`DELETE ${API}/hooks/77`]: { data: { deleted: true } } });
  const op = app.triggers.repair_status_changed.operation;
  assert.deepEqual(await op.performSubscribe(z, bundle), { id: '77' });
  assert.deepEqual(sent[0].body, { event: 'repair.status_changed', target_url: bundle.targetUrl });
  assert.deepEqual(await op.performUnsubscribe(z, bundle), { deleted: true });
  assert.equal(sent[1].method, 'DELETE');
});

test('a hook body is passed straight through, and samples come from the POS', async () => {
  const body = { id: 'sale.completed:9', event: 'sale.completed', data: { sale: { id: 9 } } };
  bundle = { authData: auth, cleanedRequest: body };
  const op = app.triggers.sale_completed.operation;
  assert.deepEqual(op.perform({}, bundle), [body]);
  const { z } = fakeZ({ [`GET ${API}/samples/sale.completed`]: { data: [body] } });
  assert.deepEqual(await op.performList(z, bundle), [body]);
});

test('create customer and find repair call the right addresses', async () => {
  bundle = { authData: auth, inputData: { name: 'Sam', email: 'sam@example.com', reference: 'RA-R12' } };
  const { z, sent } = fakeZ({ [`POST ${API}/customers`]: { status: 201, data: { id: 5, created: true } }, [`GET ${API}/repairs`]: { data: [{ id: 12 }] } });
  assert.deepEqual(await app.creates.create_customer.operation.perform(z, bundle), { id: 5, created: true });
  assert.deepEqual(sent[0].body, { name: 'Sam', email: 'sam@example.com', phone: undefined });
  assert.deepEqual(await app.searches.find_repair.operation.perform(z, bundle), [{ id: 12 }]);
  assert.deepEqual(sent[1].params, { reference: 'RA-R12' });
});

test('a refused key gives a clear message', async () => {
  bundle = { authData: auth };
  const { z } = fakeZ({ [`GET ${API}/me`]: { status: 401, data: { error: 'Unauthorized' } } });
  await assert.rejects(app.authentication.test(z, bundle), (e) => e.code === 'AuthenticationError' && /POS > Integrations/.test(e.message));
});
