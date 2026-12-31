'use strict';
// Screen help in the installed app, against a pretend POS inside this file. Made-up pages only.
// usage: node screen-help.js <the app> <empty folder for its settings> <folder for the pictures> [more words for the app]
const http = require('http'), fs = require('fs'), path = require('path'), crypto = require('crypto'), { spawn } = require('child_process');
const [, , exe, data, out, ...more] = process.argv, POS = 'http://127.0.0.1:8099', PORT = 9444;
fs.mkdirSync(out, { recursive: true });
let help = null, bad = 0;
const later = ms => new Promise(r => setTimeout(r, ms));
const until = async (f, ms = 15000) => { const t = Date.now(); for (;;) { const v = await Promise.resolve().then(f).catch(() => null); if (v) return v; if (Date.now() - t > ms) return null; await later(100); } };
const ok = (what, v, more_) => { console.log((v ? 'ok    ' : 'FAIL  ') + what + (v ? '' : ' ' + JSON.stringify(more_ === undefined ? null : more_))); if (!v) bad++; return v; };
const page = extra => '<!doctype html><title>Pretend POS</title><body style="font:20px sans-serif;background:#eaf4ff"><h1>Pretend POS</h1><p>Made-up page for a test.</p>' + extra;

http.createServer((q, s) => {
  const u = new URL(q.url, POS), json = (c, o) => { s.writeHead(c, { 'Content-Type': 'application/json' }); s.end(JSON.stringify(o)); }, got = [];
  q.on('data', c => got.push(c)); q.on('end', () => {
    const body = Buffer.concat(got), p = u.pathname, api = '/api/v1/desktop/';
    if (p === api + 'enrol') return json(201, { enrol_secret: 'x', pairing_code: 'TEST-CODE' });
    if (p === api + 'enrol/claim') return json(200, { status: 'active', device_token: 'pretend' });
    if (p === api + 'session') return json(200, { device_id: 1, name: 'Test', offline_until: new Date(Date.now() + 36e5).toISOString(), staff: [], offline_scope: [], computer: { stops: 0 } });
    if (p === api + 'catalogue') return json(200, { products: [] });
    if (p === api + 'update') return json(200, { newer: false });
    if (p === api + 'computer') return json(200, { stops: 0, eva: { may: false, why: 'not_ready' }, help: { may: true }, job_minutes: 15, help_request: help && help.state !== 'ended' ? { id: help.id, state: help.state, name: 'Sam Sample', seconds: 60 } : null });
    if (p === api + 'computer/log') return json(200, { kept: JSON.parse(body).lines.map(l => l.id) });
    if (help && p === '/pos/this-computer/1/help/' + help.id + '/who') return json(200, { name: 'Olive Sample', may: true, proof: 'once' });
    if (help && p === api + 'help/' + help.id + '/allow') { help.state = 'live'; help.what = JSON.parse(body).what; return json(200, { key: help.key.toString('base64'), seconds: 1800 }); }
    if (help && p === api + 'help/' + help.id + '/end') { if (help.state !== 'ended') help.why = JSON.parse(body).why; help.state = 'ended'; return json(200, { ok: true }); }
    if (help && p === api + 'help/' + help.id + '/picture') {
      const n = Number(u.searchParams.get('n')); help.note = u.searchParams.get('note');
      if (body.length) try {
        const d = crypto.createDecipheriv('aes-256-gcm', help.key, body.subarray(0, 12)); d.setAAD(Buffer.from(help.id + ':' + n)); d.setAuthTag(body.subarray(-16));
        const jpg = Buffer.concat([d.update(body.subarray(12, -16)), d.final()]); if (jpg.readUInt16BE(0) !== 0xffd8) throw new Error('not a picture'); help.pictures.push(jpg.length); help.last = jpg;
      } catch (e) { help.broken = e.message; }
      return json(help.state === 'live' ? 200 : 410, { state: help.state, left: 1700 });
    }
    s.writeHead(200, { 'Content-Type': 'text/html' }); s.end(page(p === '/pos/till' ? '<input type="password" value="">' : ''));
  });
}).listen(8099, '127.0.0.1', go);

/** Runs a line in one of the app's own windows: 'ask', 'bar' or the main one. */
async function say(where, js) {
  const all = (await (await fetch('http://127.0.0.1:' + PORT + '/json/list')).json()).filter(p => p.type === 'page');
  const t = all.find(p => (where === 'main' ? !p.url.includes('/help-') : p.url.includes('/help-' + where))); if (!t) return undefined;
  const w = new WebSocket(t.webSocketDebuggerUrl); await new Promise((y, n) => { w.onopen = y; w.onerror = n; });
  try { w.send(JSON.stringify({ id: 1, method: 'Runtime.evaluate', params: { expression: js, awaitPromise: true, returnByValue: true, userGesture: true } }));
    const r = await new Promise(y => { w.onmessage = m => y(JSON.parse(m.data).result); w.onclose = () => y({}); setTimeout(() => y({}), 15000); }); return r && r.result && r.result.value;
  } finally { w.close(); }
}
const offer = async () => { help = { id: crypto.randomUUID(), state: 'offered', key: crypto.randomBytes(32), pictures: [], note: null }; await say('main', 'raTill.wake()'); return until(() => say('ask', 'document.title')); };
const allow = async nth => { await until(() => say('ask', "!document.getElementById('yes').disabled")); await say('ask', `document.querySelectorAll('[name=what]')[${nth}].click();document.getElementById('yes').click()`); return until(() => say('bar', 'document.title')); };

async function go() {
  const app = spawn(exe, ['--remote-debugging-port=' + PORT, '--user-data-dir=' + data, ...more], { stdio: 'ignore' }); let gone = false; app.on('exit', () => { gone = true; });
  ok('the app opens', await until(() => say('main', "typeof till==='object'"), 60000));
  await say('main', `till.setup('${POS}','Test')`); await say('main', 'till.claim()'); await say('main', "till.openPos();'opening'");
  ok('the pretend POS is showing', await until(() => say('main', "location.origin==='" + POS + "'&&document.readyState==='complete'")));
  const caught = await say('main', "(async()=>{const o=[];for(const f of [()=>navigator.mediaDevices.getDisplayMedia({video:true}),()=>navigator.mediaDevices.getUserMedia({audio:false,video:{mandatory:{chromeMediaSource:'desktop',chromeMediaSourceId:'screen:0:0'}}}),()=>navigator.mediaDevices.getUserMedia({audio:false,video:{mandatory:{chromeMediaSource:'screen'}}})])try{(await f());o.push('GOT IT')}catch(e){o.push(e.name)}return o.join()})()");
  ok('a page cannot see the screen by itself: ' + caught, caught && !caught.includes('GOT'), caught);

  ok('the box opens', await offer()); await later(1500); await say('ask', "document.getElementById('no').click()");
  ok("Don't allow: no picture", await until(() => help.why === 'refused') && !help.pictures.length, help.why);

  for (const [nth, what] of [[0, 'window'], [1, 'screen']]) {
    await offer(); ok(what + ': the red bar shows', await allow(nth));
    ok(what + ': pictures arrive and open', await until(() => help.pictures.length >= 4) && !help.broken && help.what === what, [help.pictures, help.broken, help.what, help.note]);
    if (!help.last) continue;
    fs.writeFileSync(path.join(out, what + '.jpg'), help.last); console.log('      sizes in bytes: ' + help.pictures.join(' '));
    if (what === 'window') {
      const n0 = await say('main', "location.href='/pos/till';1"); ok('a password box hides it', n0 && await until(() => help.note === 'private')); const n = help.pictures.length; await later(2500); ok('and it stays hidden', help.pictures.length === n);
      await say('main', "location.href='/pos';1"); ok('and comes back', await until(() => help.pictures.length > n));
      await say('bar', "document.getElementById('pause').click()"); ok('Pause', await until(() => help.note === 'paused')); const m = help.pictures.length; await later(2500); ok('nothing is sent while paused', help.pictures.length === m);
      await say('bar', "document.getElementById('pause').click()"); ok('Carry on', await until(() => help.pictures.length > m));
      const t = Date.now(); await say('bar', "document.getElementById('stop').click()"); ok('Stop sharing', await until(() => help.why === 'stopped_shop'), help.why); console.log('      the POS heard after ' + (Date.now() - t) + ' ms');
      ok('the bar has gone', await until(async () => !(await say('bar', '1')))); const z = help.pictures.length; await later(2500); ok('nothing after Stop', help.pictures.length === z);
    } else {
      await say('main', "window.close();1"); ok('closing the app ends it', await until(() => help.why === 'app_closed', 10000), help.why); ok('and the app is gone', await until(() => gone, 10000));
    }
  }
  if (!gone) app.kill();
  console.log(bad ? bad + ' failed' : 'screen help works in this app'); process.exit(bad ? 1 : 0);
}
setTimeout(() => { console.log('FAIL  took too long'); process.exit(1); }, 170000);
