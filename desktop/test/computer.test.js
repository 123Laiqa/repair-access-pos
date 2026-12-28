'use strict';
const test = require('node:test'), assert = require('node:assert');
const { Computer, SILENCE_MS } = require('../src/computer');
const yes = { stops: 0, eva: { may: true }, help: { may: true }, job_minutes: 15 };
function make(reply = yes) {
  const c = { t: 1e12, reply: { status: 200, json: reply }, sent: [], saved: 0 };
  c.client = { state: {}, save: () => { c.saved++; }, call: async (m, u, b) => { if (c.reply === null) throw new Error('offline'); if (m === 'POST') { c.sent.push(...b.lines); return { status: 200, json: { kept: b.lines.map(l => l.id) } }; } return c.reply; } };
  c.pc = new Computer({ client: c.client, now: () => c.t }); return c;
}
test('both parts are off until the POS says yes', async () => {
  const c = make({ stops: 0, eva: { may: false, why: 'not_ready' }, help: { may: false, why: 'not_ready' } });
  assert.equal(c.pc.whyNot('eva'), 'no_answer');
  await assert.rejects(c.pc.start('eva', 'A job', () => {}), /not_ready/); await assert.rejects(c.pc.start('help', 'Look', () => {}), /not_ready/);
  assert.equal(c.pc.job, null); assert.match(c.pc.lines[0].words, /Did not start/);
  assert.equal(c.pc.whyNot('anything else'), 'unknown');
  const d = make({ stops: 0 }); await assert.rejects(d.pc.start('eva', 'x', () => {}), /switched_off/);
});
test('one job at a time, and Stop ends it at once without the internet', async () => {
  const c = make(); const ended = [];
  await c.pc.start('eva', 'Order screens', w => ended.push(w));
  await assert.rejects(c.pc.start('help', 'Look', () => {}), /already running/);
  c.reply = null; assert.equal(c.pc.stop('You pressed Stop'), true);
  assert.deepEqual(ended, ['You pressed Stop']); assert.equal(c.pc.stop('again'), false); assert.equal(ended.length, 1);
});
test('a Stop from the phone, the Shut down button, a removed till and silence all end the job', async () => {
  for (const [change, want] of [
    [c => { c.reply = { status: 200, json: { ...yes, stops: 1 } }; }, /from the POS/],
    [c => { c.reply = { status: 423, json: {} }; }, /shut down/],
    [c => { c.reply = { status: 401, json: {} }; }, /not allowed/],
    [c => { c.reply = { status: 200, json: { ...yes, eva: { may: false, why: 'switched_off' } } }; }, /switched off/],
    [c => { c.reply = null; c.t += SILENCE_MS + 1; }, /no answer/],
    [c => { c.t += 15 * 60000; }, /time is up/],
  ]) { const c = make(); let end = null; await c.pc.start('eva', 'Order screens', w => { end = w; }); change(c); await c.pc.ask(); assert.match(String(end), want); assert.equal(c.pc.job, null); }
});
test('a short drop in the connection does not end the job', async () => {
  const c = make(); await c.pc.start('eva', 'A', () => assert.fail()); c.reply = null; c.t += 5000; await c.pc.ask(); assert.ok(c.pc.job);
});
test('a job that fails while ending is still over', async () => { const c = make(); await c.pc.start('help', 'A', () => { throw new Error('x'); }); assert.equal(c.pc.stop('Stop'), true); assert.equal(c.pc.job, null); });
test('the record waits for the internet and is sent once', async () => {
  const c = make(); c.reply = null; c.pc.write('app', 'One'); c.pc.write('eva', 'Two', 'shop.example');
  assert.equal(await c.pc.send(), false); assert.equal(new Computer({ client: c.client }).lines.length, 2);
  c.reply = { status: 200, json: yes }; assert.equal(await c.pc.send(), true); assert.equal(c.sent.length, 2); assert.equal(c.pc.lines.length, 0); assert.equal(c.client.state.computerLines.length, 0);
});
