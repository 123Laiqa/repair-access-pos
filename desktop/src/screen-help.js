'use strict';
// Screen help, see only. The shop asks on the POS, somebody at Repair Access offers, and this asks the owner or a manager in a box
// that belongs to the app. Nothing is captured before Allow, and every rule in computer.js applies while it runs.
// This file decides; main.js hands it the windows and the capture, so all of it can be tested without a screen.
const crypto = require('crypto');
const SEND_MS = 1000, QUIET_MS = 3000, SEND_WAIT_MS = 8000;

/** The words of a stop, as the POS knows them. */
function reason(words) {
  const w = String(words || '');
  return /app was closed|set up again|update/.test(w) ? 'app_closed' : /time is up/.test(w) ? 'time_up' : /no answer/.test(w) ? 'lost' : /shut down/.test(w) ? 'shut_down'
    : /could not|bar was closed|screen is no longer/i.test(w) ? 'failed' : /switched off|shop off|not allowed|stopped for all/.test(w) ? 'switched_off' : 'stopped_shop';
}
/** AES-256-GCM: twelve bytes of its own, the picture, the check at the end. Tied to this session and this number, so it can't be used twice. */
function seal(key, uid, n, picture) {
  const iv = crypto.randomBytes(12), c = crypto.createCipheriv('aes-256-gcm', key, iv); c.setAAD(Buffer.from(uid + ':' + n));
  return Buffer.concat([iv, c.update(picture), c.final(), c.getAuthTag()]);
}

class ScreenHelp {
  /**
   * @param {object} o
   *  client, computer  the till's connection, and the rules and Stop (computer.js)
   *  who(id)           who is signed in to the POS here: { name, may, proof }, or null
   *  ask(info)         shows the box; resolves { allow, what, screen } or null when it was closed. closeAsk() takes it away
   *  capture(what)     { picture: Buffer } or { note: 'private' | 'none' }, or throws when there is nothing left to capture
   *  bar               { show(name), update({left, paused}), ok(), hide() }
   *  say(words)        a plain message to the person at the computer
   */
  constructor(o) { Object.assign(this, o); this.now = o.now || (() => Date.now()); this.live = null; this.asking = null; this.answered = new Set(); this.over = new Map(); this.stops = 0; this.goodbye = Promise.resolve(); }

  /** Called after each answer from the POS. */
  async onRules(rules) {
    const h = rules && rules.help_request;
    if (this.asking && (!h || h.id !== this.asking || !['offered', 'live'].includes(h.state))) this.closeAsk();
    if (!h) return;
    // Running there but not here: it ended a moment ago and the POS hasn't heard, or the app was closed or fell over. A session is never picked up again.
    if (h.state === 'live' && !this.live && !this.asking) { this.tell(h.id, this.over.get(h.id) || 'app_closed'); return; }
    if (h.state === 'offered' && !this.live && !this.asking && !this.answered.has(h.id)) await this.offer(h);
  }

  /** Stop, pressed at any moment. The seconds between Allow and the first picture have no job to end yet, so whatever is starting looks at this number. */
  cancel() { this.stops++; if (this.asking) this.closeAsk(); }

  async offer(h) {
    const stops = this.stops, stopped = () => this.stops !== stops;
    this.asking = h.id; this.answered.add(h.id);
    try {
      const me = await this.who(h.id);
      if (stopped()) { await this.tell(h.id, 'stopped_shop'); return; }
      const a = await this.ask({ id: h.id, name: h.name || 'Somebody', me: me ? me.name : null, may: !!(me && me.may), seconds: h.seconds });
      if (stopped()) { await this.tell(h.id, 'stopped_shop'); return; }
      if (a === 'gone') return;
      const now = await this.who(h.id); // whoever is signed in when the button is pressed
      if (!a || a.allow !== true) { await this.tell(h.id, 'refused', now && now.proof); return; }
      if (!now || !now.may) { this.say('An owner or manager needs to be signed in to the POS here to allow this.'); await this.tell(h.id, 'refused', now && now.proof); return; }
      await this.start(h, a, now.proof, stopped);
    } finally { this.asking = null; }
  }

  async start(h, a, proof, stopped = () => false) {
    if (stopped()) { await this.tell(h.id, 'stopped_shop'); return; }
    const live = { id: h.id, name: h.name, what: a.what === 'screen' ? 'screen' : 'window', screen: a.screen || null, n: 0, paused: false, key: null, sent: 0, bytes: 0 };
    try { await this.computer.start('help', 'Screen help from ' + h.name, why => this.ended(live, why)); }
    catch (e) { this.say('Screen help did not start. Nobody can see this screen.'); await this.tell(h.id, 'failed'); return; }
    if (stopped()) { this.computer.stop('Stop was pressed'); return; }
    this.live = live;
    let r = null; try { r = await this.client.call('POST', '/api/v1/desktop/help/' + h.id + '/allow', { proof, what: live.what }, true, SEND_WAIT_MS); } catch (e) { /* no internet */ }
    if (this.live !== live) return; // Stop was pressed while we waited
    if (!r || r.status !== 200 || !r.json || !r.json.key) { this.computer.stop('Could not start'); this.say('Screen help did not start. Nobody can see this screen. Ask again.'); return; }
    live.key = Buffer.from(r.json.key, 'base64');
    live.until = this.now() + Math.min(1800, Number(r.json.seconds) || 0) * 1000;
    try { await this.bar.show(live.name); } catch (e) { this.computer.stop('Could not show the red bar'); return; }
    if (this.live !== live) { this.bar.hide(); return; } // stopped while the bar was opening
    this.loop(live);
  }

  left() { return this.live && this.live.until ? Math.max(0, Math.ceil((this.live.until - this.now()) / 1000)) : 0; }

  async loop(live) {
    while (this.live === live) {
      const began = Date.now(), was = live.paused;
      await this.once(live);
      if (this.live !== live) return;
      if (live.paused !== was) continue; // Pause or Carry on was pressed meanwhile: the POS hears it now, not after the wait
      await new Promise(done => { live.wake = done; live.timer = setTimeout(done, Math.max(100, (live.paused ? QUIET_MS : SEND_MS) - (Date.now() - began))); });
    }
  }

  /** One look and one send. Sharing and the red bar go together: without the bar it stops. */
  async once(live) {
    if (this.left() <= 0) { this.computer.stop('Stopped: time is up'); return; }
    if (!this.bar.ok()) { this.computer.stop('Stopped: the red bar was closed'); return; }
    this.bar.update({ left: this.left(), paused: live.paused });
    let shot = { note: 'paused' };
    if (!live.paused) {
      try { shot = await this.capture(live); } catch (e) { if (this.live === live) this.computer.stop('Stopped: that screen is no longer there'); return; }
      if (this.live !== live) return;
      if (live.paused) shot = { note: 'paused' }; // pressed while the picture was being taken: it is dropped here
    }
    await this.send(live, shot);
  }

  async send(live, shot) {
    const n = ++live.n, body = shot.picture ? seal(live.key, live.id, n, shot.picture) : null;
    const cut = live.cut = new AbortController(); const t = setTimeout(() => cut.abort(), SEND_WAIT_MS);
    try {
      const r = await this.client.raw('/api/v1/desktop/help/' + live.id + '/picture?n=' + n + (body ? '' : '&note=' + (shot.note || 'none')), body, cut.signal);
      if (this.live !== live) return;
      if (r.status === 200) { live.sent++; live.bytes += body ? body.length : 0; }
      else if ([401, 403, 404, 410, 423].includes(r.status)) this.computer.stop(r.status === 423 ? 'Stopped: the POS is shut down' : 'Stopped from the POS');
    } catch (e) { /* no internet, or cut off by Pause: computer.js stops it when the POS stays quiet */ }
    finally { clearTimeout(t); }
  }

  /** A picture on its way is cut off at once, and the POS is told, which takes the last one off the viewer's page. */
  pause(on) {
    const l = this.live; if (!l || !l.key || l.paused === !!on) return;
    l.paused = !!on; if (l.cut) l.cut.abort();
    this.bar.update({ left: this.left(), paused: l.paused });
    if (l.wake) l.wake();
  }

  /** The job is over, whoever ended it: computer.js calls this once. Everything on this computer stops before the POS is told. */
  ended(live, why) {
    if (this.live === live) this.live = null;
    live.paused = true; live.key = null; clearTimeout(live.timer); if (live.wake) live.wake(); if (live.cut) live.cut.abort();
    try { this.bar.hide(); } catch (e) { /* already gone */ }
    this.over.set(live.id, reason(why)); this.goodbye = this.tell(live.id, reason(why));
  }

  async tell(id, why, proof) {
    try { await this.client.call('POST', '/api/v1/desktop/help/' + id + '/end', Object.assign({ why }, proof ? { proof } : {}), true, SEND_WAIT_MS); } catch (e) { /* no internet: the POS ends it itself after 20 seconds */ }
  }
}
module.exports = { ScreenHelp, seal, reason, SEND_MS };
