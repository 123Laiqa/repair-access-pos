// node --test tools/store-upload/play-upload.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { createVerify, generateKeyPairSync } from 'node:crypto';
import { readAccount, signedAssertion, upload } from './play-upload.mjs';

// A throwaway key made for each test run.
const { publicKey, privateKey } = generateKeyPairSync('rsa', { modulusLength: 2048, publicKeyEncoding: { type: 'spki', format: 'pem' }, privateKeyEncoding: { type: 'pkcs8', format: 'pem' } });
const account = { type: 'service_account', client_email: 'robot@example.iam.gserviceaccount.com', private_key: privateKey };
const reply = (status, body) => ({ ok: status < 400, status, json: async () => body });

test('the sign-in is signed with the service account key', () => {
  const [h, p, s] = signedAssertion(account, 1000).split('.');
  assert.ok(createVerify('RSA-SHA256').update(`${h}.${p}`).verify(publicKey, s, 'base64url'));
  const claims = JSON.parse(Buffer.from(p, 'base64url'));
  assert.equal(claims.iss, account.client_email);
  assert.equal(claims.exp, 2800);
});

test('the file goes to internal testing as a draft, and is saved last', async () => {
  const calls = [];
  const fetcher = async (url, o) => {
    calls.push([o.method, url, o.body]);
    if (url.includes('oauth2')) return reply(200, { access_token: 't' });
    if (url.includes('/bundles')) return reply(200, { versionCode: 42 });
    return reply(200, { id: 'e1' });
  };
  assert.equal(await upload({ account, packageName: 'uk.co.example', file: Buffer.from('aab'), name: '1.0', fetcher }), 42);
  const track = calls.find(([, url]) => url.includes('/tracks/'));
  assert.match(track[1], /\/tracks\/internal$/);
  assert.deepEqual(JSON.parse(track[2]).releases, [{ name: '1.0', status: 'draft', versionCodes: ['42'] }]);
  assert.match(calls.at(-1)[1], /e1:commit$/);
});

test('a refused upload is never saved, and the message has no key in it', async () => {
  const urls = [];
  const fetcher = async (url) => {
    urls.push(url);
    if (url.includes('oauth2')) return reply(200, { access_token: 'secret-token' });
    return url.includes('/bundles') ? reply(403, { error: { message: 'The caller does not have permission' } }) : reply(200, { id: 'e1' });
  };
  await assert.rejects(upload({ account, packageName: 'x', file: Buffer.from(''), name: 'n', fetcher }), (e) => {
    assert.match(e.message, /Users and permissions/);
    assert.ok(!e.message.includes('secret-token') && !e.message.includes('PRIVATE KEY'));
    return true;
  });
  assert.ok(!urls.some((u) => u.includes(':commit')));
});

test('a wrong key file is refused without repeating it', () => {
  assert.throws(() => readAccount('hunter2'), (e) => !e.message.includes('hunter2'));
  assert.throws(() => readAccount('{"type":"authorized_user"}'), /not a service account/);
});
