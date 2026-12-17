// node --test mobile/staff/tests  (no install needed)
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const src = readFileSync(new URL('../src/lock.js', import.meta.url), 'utf8');
const { origin, effectiveServer, assertSameOrigin } = await import('data:text/javascript,' + encodeURIComponent(src));
const STAGING = 'https://staging.example.test';
const LIVE = 'https://pos.example.test';

test('the locked build always uses its build-time origin and ignores a saved address', () => {
  assert.equal(effectiveServer({ locked: true, lockedServer: STAGING, saved: LIVE }), STAGING);
  assert.equal(effectiveServer({ locked: false, lockedServer: '', saved: LIVE }), LIVE);
});

test('the locked build refuses a missing, plain-http or path-bearing origin', () => {
  for (const bad of ['', 'http://staging.example.test', STAGING + '/pos', 'javascript:alert(1)']) {
    assert.throws(() => effectiveServer({ locked: true, lockedServer: bad, saved: null }));
  }
});

test('requests and responses for the live POS or any other origin are refused', () => {
  assertSameOrigin(STAGING + '/api/v1/staff/auth/login', STAGING);
  for (const other of [LIVE + '/api/v1/staff/auth/login', 'https://staging.example.test.evil.test/x', 'https://user@evil.test/', 'http://staging.example.test/x', '']) {
    assert.throws(() => assertSameOrigin(other, STAGING), e => e.refused === true);
  }
});

test('origin is case-insensitive and keeps the port', () => {
  assert.equal(origin('HTTPS://Staging.Example.Test:8443/a?b'), 'https://staging.example.test:8443');
  assert.equal(origin('https://a.test@b.test/'), null);
});
