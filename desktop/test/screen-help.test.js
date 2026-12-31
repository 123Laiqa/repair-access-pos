'use strict';
const test = require('node:test'), assert = require('node:assert'), crypto = require('node:crypto');
const { Computer } = require('../src/computer');
const { ScreenHelp, seal, reason } = require('../src/screen-help');
const { hidden, hiddenAddress } = require('../src/private-pages');
const ID = 'abc-1', offer = { id: ID, state: 'offered', name: 'Sam Helper', seconds: 120 }, PIC = Buffer.from('JPEG-of-a-made-up-page');
const later = ms => new Promise(r => setTimeout(r, ms));

function make(o = {}) {
  const c = { t: 1e12, calls: [], pics: [], said: [], bar: [], shots: 0, key: crypto.randomBytes(32), rules: { stops: 0, eva: { may: true }, help: { may: true }, job_minutes: 15 }, rawStatus: 200, online: true,
    me: { name: 'Olive Owner', may: true, proof: 'p1' }, answer: { allow: true, what: 'window' }, barOk: true, allowStatus: 200 };
  Object.assign(c, o);
  c.client = { state: {}, save() {}, call: async (m, u, b) => {
    if (!c.online) throw new Error('offline'); c.calls.push([m, u, b]);
    if (u.endsWith('/computer')) return { status: 200, json: c.rules };
    if (u.endsWith('/allow')) return { status: c.allowStatus, json: c.allowStatus === 200 ? { key: c.key.toString('base64'), seconds: 1800 } : {} };
    return { status: 200, json: { kept: b && b.lines ? b.lines.map(l => l.id) : [] } };
  }, raw: async (u, body, signal) => {
    if (c.hang) await new Promise((_, no) => signal.addEventListener('abort', () => no(new Error('aborted'))));
    if (!c.online) throw new Error('offline'); c.pics.push([u, body]); return { status: c.rawStatus };
  } };
  c.pc = new Computer({ client: c.client, now: () => c.t });
  c.h = new ScreenHelp({ client: c.client, computer: c.pc, now: () => c.t, who: async () => c.me, ask: async i => { c.asked = i; return typeof c.answer === 'function' ? c.answer() : c.answer; }, closeAsk: () => { c.closed = true; },
    capture: async () => { c.shots++; return c.shot ? c.shot() : { picture: PIC }; }, say: w => c.said.push(w),
    bar: { show: async n => c.bar.push('show ' + n), update: s => { c.last = s; }, ok: () => c.barOk, hide: () => c.bar.push('hide') } });
  c.ends = () => c.calls.filter(x => x[1].endsWith('/end')).map(x => x[2].why);
  c.go = async () => { await c.h.onRules({ help_request: offer }); await later(20); };
  c.over = () => { assert.equal(c.h.live, null); assert.equal(c.pc.job, null); assert.equal(c.bar.at(-1), 'hide'); };
  return c;
}

test('Allow: the bar first, then encrypted pictures only this session can open', async () => {
  const c = make(); await c.go();
  assert.deepEqual([c.asked.name, c.asked.me, c.asked.may], ['Sam Helper', 'Olive Owner', true]);
  assert.deepEqual(c.calls.find(x => x[1].endsWith('/allow'))[2], { proof: 'p1', what: 'window' });
  assert.equal(c.bar[0], 'show Sam Helper'); assert.equal(c.pics.length, 1); assert.match(c.pics[0][0], /picture\?n=1$/);
  const b = c.pics[0][1]; assert.equal(b.includes(PIC), false);
  const open = aad => { const d = crypto.createDecipheriv('aes-256-gcm', c.key, b.subarray(0, 12)); d.setAAD(Buffer.from(aad)); d.setAuthTag(b.subarray(-16)); return Buffer.concat([d.update(b.subarray(12, -16)), d.final()]); };
  assert.deepEqual(open(ID + ':1'), PIC); assert.throws(() => open(ID + ':2')); assert.throws(() => open('other:1'));
  c.pc.stop('You pressed Stop sharing'); c.over(); assert.deepEqual(c.ends(), ['stopped_shop']);
});
test("nothing is captured for Don't allow, a closed box, no answer, or somebody who may not", async () => {
  for (const [o, ends] of [[{ answer: { allow: false } }, ['refused']], [{ answer: null }, ['refused']], [{ answer: 'gone' }, []], [{ me: { name: 'Tess Till', may: false, proof: 'p' } }, ['refused']], [{ me: null }, ['refused']]]) {
    const c = make(o); await c.go(); assert.equal(c.shots, 0); assert.equal(c.pics.length, 0); assert.equal(c.bar.length, 0); assert.equal(c.pc.job, null); assert.deepEqual(c.ends(), ends);
    assert.equal(c.calls.some(x => x[1].endsWith('/allow')), false);
  }
});
test('whoever is signed in when Allow is pressed is the one who counts', async () => {
  const c = make(); c.answer = () => { c.me = { name: 'Tess Till', may: false, proof: 'p2' }; return { allow: true, what: 'window' }; };
  await c.go(); assert.equal(c.shots, 0); assert.match(c.said[0], /owner or manager/);
});
test('the POS saying no, or no internet, at Allow: nothing is captured', async () => {
  for (const s of [403, 409, 503]) { const c = make({ allowStatus: s }); await c.go(); assert.equal(c.shots, 0); assert.equal(c.pc.job, null); assert.equal(c.bar.includes('show Sam Helper'), false); }
  const d = make(); d.answer = () => { d.online = false; return { allow: true, what: 'window' }; }; await d.go(); assert.equal(d.shots, 0); assert.equal(d.pc.job, null);
});
test('an offer is asked once, and a session left from before is ended, not picked up', async () => {
  const c = make({ answer: { allow: false } }); await c.go(); c.asked = null; await c.go(); assert.equal(c.asked, null);
  const d = make(); await d.h.onRules({ help_request: { id: 'old', state: 'live', name: 'Sam' } }); assert.equal(d.shots, 0); assert.deepEqual(d.ends(), ['app_closed']);
  // an answer from just before a Stop doesn't change why it ended
  const e = make(); await e.go(); e.pc.stop('You pressed Stop'); await e.h.onRules({ help_request: { id: ID, state: 'live', name: 'Sam' } }); assert.deepEqual(e.ends(), ['stopped_shop', 'stopped_shop']);
});
test('the box goes when the request does', async () => {
  const c = make(); let done; c.answer = () => new Promise(r => { done = r; }); const p = c.h.onRules({ help_request: offer }); await later(5);
  await c.h.onRules({ help_request: null }); assert.equal(c.closed, true); done('gone'); await p; assert.equal(c.shots, 0);
});
test('Pause: the picture being sent is cut off, nothing more is captured, and the POS is told at once', async () => {
  const c = make({ hang: true }); await c.go(); assert.equal(c.shots, 1); assert.equal(c.pics.length, 0);
  c.hang = false; c.h.pause(true); await later(20);
  assert.equal(c.shots, 1); assert.equal(c.pics.length, 1); assert.match(c.pics[0][0], /n=2&note=paused$/); assert.equal(c.pics[0][1], null); assert.equal(c.last.paused, true);
  c.h.pause(false); await later(20); assert.equal(c.shots, 2); assert.ok(c.pics.at(-1)[1]); c.pc.stop('x');
});
test('Pause or Stop pressed while the picture is being taken: that picture is dropped', async () => {
  let done; const c = make({ shot: () => new Promise(r => { done = r; }) }); await c.go(); c.h.pause(true); done({ picture: PIC }); await later(20);
  assert.equal(c.pics.every(p => p[1] === null), true); assert.equal(c.pics.length > 0, true); c.pc.stop('x');
  const d = make({ shot: () => new Promise(r => { done = r; }) }); await d.go(); d.pc.stop('You pressed Stop'); done({ picture: PIC }); await later(20); assert.equal(d.pics.length, 0); d.over();
});
test('a private page is told, never sent', async () => { const c = make({ shot: () => ({ note: 'private' }) }); await c.go(); assert.match(c.pics[0][0], /note=private/); assert.equal(c.pics[0][1], null); c.pc.stop('x'); });
test('the POS ending it, the bar gone, time up, a lost screen and a silent POS all stop it', async () => {
  for (const [change, why] of [[c => { c.rawStatus = 410; }, 'stopped_shop'], [c => { c.rawStatus = 423; }, 'shut_down'], [c => { c.barOk = false; }, 'failed'], [c => { c.h.live.until = c.t; }, 'time_up'], [c => { c.shot = () => { throw new Error('gone'); }; }, 'failed']]) {
    const c = make(); await c.go(); change(c); c.h.live.wake(); await later(20); c.over(); assert.deepEqual(c.ends(), [why]);
  }
  const d = make(); await d.go(); d.online = false; d.t += 21000; d.pc.check(); d.over(); // nothing answers, so nothing is waited for
  const n = d.shots; await later(1100); assert.equal(d.shots, n);
});
test('Stop in the moments between Allow and the first picture', async () => {
  const stop = c => { c.h.cancel(); c.pc.stop('You pressed Stop'); };
  for (const at of ['box', 'who', 'rules', 'allow', 'bar']) {
    const c = make(); let pressed = false; const once = () => { if (!pressed) { pressed = true; stop(c); } };
    if (at === 'box') c.answer = () => { once(); return 'gone'; };
    if (at === 'who') { let n = 0; c.h.who = async () => { if (++n === 2) once(); return c.me; }; }
    const call = c.client.call; c.client.call = async (m, u, b) => { const r = await call(m, u, b); if ((at === 'rules' && u.endsWith('/computer')) || (at === 'allow' && u.endsWith('/allow'))) once(); return r; };
    if (at === 'bar') c.h.bar.show = async () => { once(); await later(5); c.bar.push('show'); };
    await c.go(); assert.ok(pressed, at); assert.equal(c.shots, 0, at); assert.equal(c.pics.length, 0, at); assert.equal(c.pc.job, null, at); assert.equal(c.h.live, null, at);
    assert.ok(!c.bar.length || c.bar.at(-1) === 'hide', at); assert.deepEqual([...new Set(c.ends())], ['stopped_shop'], at);
  }
});
test('the thirty minutes are kept by the app too', async () => { const c = make(); await c.go(); c.pc.heardAt = c.t += 30 * 60000; c.pc.check(); c.over(); assert.deepEqual(c.ends(), ['time_up']); });
test('reasons', () => { for (const [w, r] of [['Stopped: the app was closed', 'app_closed'], ['Stopped: time is up', 'time_up'], ['Stopped: no answer from the POS', 'lost'], ['Stopped: the POS is shut down', 'shut_down'], ['Stopped: switched off', 'switched_off'], ['You pressed Stop', 'stopped_shop'], [undefined, 'stopped_shop']]) assert.equal(reason(w), r); });
test('two pictures never share a number to encrypt with', () => { const k = crypto.randomBytes(32); assert.notDeepEqual(seal(k, 'a', 1, PIC), seal(k, 'a', 1, PIC)); });

const POS = 'https://pos.example';
test('addresses that are always hidden', () => {
  for (const u of ['/login', '/auth/mfa', '/account/security', '//login', '/%6cogin', '/LOGIN', '/pos/integrations', '/pos/settings/stripe', '/pos/my-pin', '/pos/lock']) assert.equal(hiddenAddress(POS + u, POS), true, u);
  for (const u of ['/pos', '/pos/repairs/5', '/pos/sales', '/pos/customers', '/pos/this-computer/3', '/pos/logs']) assert.equal(hiddenAddress(POS + u, POS), false, u);
  for (const u of ['https://pos.example.evil.test/pos', 'http://pos.example/pos', 'about:blank', '', 'view-source:' + POS + '/pos', 'file:///x/ui/till.html', 'data:text/html,x']) assert.equal(hiddenAddress(u, POS), true, u);
  assert.equal(hiddenAddress('file:///x/ui/printers.html', POS), false);
});
test('any doubt about the page hides it', async () => {
  const page = o => { const main = { url: POS + '/pos', executeJavaScript: async () => false }; return Object.assign({ isDestroyed: () => false, isCrashed: () => false, isLoadingMainFrame: () => false, getURL: () => POS + '/pos', mainFrame: Object.assign(main, { framesInSubtree: [main, ...(o.frames || [])] }) }, o); };
  assert.equal(await hidden(page({}), POS), false);
  assert.equal(await hidden(page({ isLoadingMainFrame: () => true }), POS), true);
  assert.equal(await hidden(page({ isCrashed: () => true }), POS), true);
  for (const f of [{ url: 'https://pay.example/card', executeJavaScript: async () => false }, { url: 'about:blank', executeJavaScript: async () => true }, { url: '', executeJavaScript: async () => { throw new Error('gone'); } }, { url: '', executeJavaScript: () => new Promise(() => {}) }]) assert.equal(await hidden(page({ frames: [f] }), POS), true, f.url);
});
