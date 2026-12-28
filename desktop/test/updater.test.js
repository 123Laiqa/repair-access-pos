'use strict';
const test = require('node:test'), assert = require('node:assert'), fs = require('fs'), os = require('os'), path = require('path'), crypto = require('crypto');
const { Updater, newer } = require('../src/updater');
const body = Buffer.from('the new app'), sum = crypto.createHash('sha256').update(body).digest('hex');
const offer = { newer: true, version: '0.3.0', bytes: body.length, sha256: sum, url: 'https://pos.example.test/f' };
function make(over = {}, o = {}) {
  const dir = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'ra-up-')), 'updates'), ran = []; let gets = 0;
  const opt = { client: { baseUrl: 'https://pos.example.test', call: async () => ({ status: 200, json: { ...offer, ...over } }) }, version: '0.2.0', platform: 'win32', dir, run: (f, r) => ran.push([f, r]), fetch: async () => { gets++; return new Response(o.body || body); }, ...o.opt };
  return { up: new Updater(opt), opt, ran, dir, gets: () => gets };
}
test('version order', () => { assert.ok(newer('0.2.10', '0.2.9')); assert.ok(!newer('0.2.0', '0.2.0')); assert.ok(!newer('0.1.9', '0.2.0')); assert.ok(!newer('1.0.0-evil', '0.2.0')); assert.ok(!newer('../../x', '0.2.0')); });
test('fetches, checks and runs the named file', async () => {
  const m = make(); assert.equal(await m.up.check(), 'ready'); assert.equal(await m.up.check(), 'ready'); assert.equal(m.gets(), 1);
  assert.equal(await m.up.install(true), true); assert.equal(fs.readFileSync(m.ran[0][0], 'utf8'), 'the new app'); assert.equal(m.ran[0][1], true);
});
test('refuses a wrong file, an older version, another address and a file that is too long', async () => {
  for (const [over, o] of [[{ sha256: 'a'.repeat(64) }], [{ version: '0.1.0' }], [{ version: '0.2.0' }], [{ url: 'https://elsewhere.example/f' }], [{}, { body: Buffer.from('the new app and more') }], [{ bytes: 1e12 }]]) {
    const m = make(over, o || {}); assert.equal(await m.up.check(), 'failed'); assert.equal(await m.up.install(), false); assert.equal(m.ran.length, 0); assert.ok(!fs.existsSync(path.join(m.dir, 'update.json')));
  }
});
test('a file changed on the disk after the check never runs', async () => { const m = make(); await m.up.check(); fs.writeFileSync(m.up.file(m.up.found), 'something bad'); assert.equal(await m.up.install(), false); assert.equal(m.ran.length, 0); });
test('two failed tries and it is thrown away; once updated the file goes', async () => {
  const m = make(); await m.up.check(); await m.up.install();
  let next = new Updater(m.opt); assert.equal(next.state, 'ready'); await next.install();
  next = new Updater(m.opt); assert.equal(next.state, 'none'); assert.ok(!fs.existsSync(m.dir));
  const k = make(); await k.up.check(); assert.equal(new Updater({ ...k.opt, version: '0.3.0' }).state, 'none'); assert.ok(!fs.existsSync(k.dir));
});
test('taken off the POS means not used here', async () => { const m = make(); await m.up.check(); m.opt.client.call = async () => ({ status: 200, json: { newer: false } }); assert.equal(await m.up.check(), 'none'); assert.ok(!fs.existsSync(m.dir)); });
test('only Windows updates itself for now', async () => { const m = make({}, { opt: { platform: 'darwin' } }); assert.equal(await m.up.check(), 'off'); });
