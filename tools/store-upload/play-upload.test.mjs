// node --test tools/store-upload/play-upload.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { upload } from './play-upload.mjs';

const token = 'made-up-token';
const reply = (status, body) => ({ ok: status < 400, status, json: async () => body });

test('the file goes to internal testing as a draft, and is saved last', async () => {
  const calls = [];
  const fetcher = async (url, o) => {
    calls.push([o.method, url, o.body]);
    assert.equal(o.headers.authorization, `Bearer ${token}`);
    return reply(200, url.includes('/bundles') ? { versionCode: 42 } : { id: 'e1' });
  };
  assert.equal(await upload({ token, packageName: 'uk.co.example', file: Buffer.from('aab'), name: '1.0', fetcher }), 42);
  const track = calls.find(([, url]) => url.includes('/tracks/'));
  assert.match(track[1], /\/tracks\/internal$/);
  assert.deepEqual(JSON.parse(track[2]).releases, [{ name: '1.0', status: 'draft', versionCodes: ['42'] }]);
  assert.match(calls.at(-1)[1], /e1:commit$/);
});

test('a refused upload is never saved, and the message has no token in it', async () => {
  const urls = [];
  const fetcher = async (url) => {
    urls.push(url);
    return url.includes('/bundles') ? reply(403, { error: { message: 'The caller does not have permission' } }) : reply(200, { id: 'e1' });
  };
  await assert.rejects(upload({ token, packageName: 'x', file: Buffer.from(''), name: 'n', fetcher }), (e) => {
    assert.match(e.message, /Users and permissions/);
    assert.ok(!e.message.includes(token));
    return true;
  });
  assert.ok(!urls.some((u) => u.includes(':commit')));
});

test('an app that is not in Play Console yet says what to do', async () => {
  await assert.rejects(upload({ token, packageName: 'x', file: Buffer.from(''), name: 'n', fetcher: async () => reply(404, {}) }), /uploaded there by hand/);
});
