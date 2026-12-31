'use strict';
// Eva and screen help on this computer. Two separate parts, both off unless the POS says yes just now.
// Nothing here opens a website or shares a screen: screen-help.js hands start() the work, and everything it may do passes through here.
// No answer from the POS means no: a running job stops when the POS has not answered for SILENCE_MS.
const crypto = require('crypto');
const PARTS = ['eva', 'help'];
const SILENCE_MS = 20000, ANSWER_MS = 10000, IDLE_ASK_MS = 60000, BUSY_ASK_MS = 3000;

class Computer {
  /** @param {object} o  client: a TillClient (its call() carries the till's own credential); version: this app's, told to the POS; now: clock, for tests */
  constructor(o) {
    this.client = o.client; this.version = o.version || null; this.now = o.now || (() => Date.now());
    this.rules = null; this.heardAt = 0; this.stops = null;
    this.job = null; // { part, name, startedAt, end }
    this.lines = (this.client.state.computerLines || []).slice(-500);
  }

  /** Why a part may not run now, or null. */
  whyNot(part) {
    if (!PARTS.includes(part)) return 'unknown';
    if (!this.rules || this.now() - this.heardAt > SILENCE_MS) return 'no_answer';
    const r = this.rules[part];
    return r && r.may === true ? null : (r && r.why) || 'switched_off';
  }

  /** Starts one job. `end` is called once, whatever ends it. One job at a time, so Eva never works while staff have control. */
  async start(part, name, end) {
    if (this.job) throw new Error('Something is already running on this computer.');
    await this.ask();
    const why = this.whyNot(part);
    if (why) { this.write(part, 'Did not start: ' + String(name).slice(0, 120) + ' (' + why.replace(/_/g, ' ') + ').'); throw new Error(why); }
    this.job = { part, name: String(name).slice(0, 120), startedAt: this.now(), end };
    this.write(part, 'Started: ' + this.job.name + '.');
    return this.job;
  }

  /** Ends the job at once, on this computer, with or without the internet. Safe to press when nothing is running. */
  stop(why) {
    const j = this.job; this.job = null;
    if (!j) return false;
    try { j.end(why); } catch (e) { /* the job is over either way */ }
    this.write(j.part, (why || 'Stopped') + ': ' + j.name + '.');
    return true;
  }

  /** Asks the POS. A Stop pressed on the phone or in Super Admin arrives as a higher number. */
  async ask() {
    let r = null;
    try { r = await this.client.call('GET', '/api/v1/desktop/computer' + (this.version ? '?version=' + this.version : ''), undefined, true, ANSWER_MS); } catch (e) { /* no internet */ }
    if (r && r.status === 200 && r.json) {
      const before = this.stops; this.rules = r.json; this.heardAt = this.now(); this.stops = Number(r.json.stops) || 0;
      if (before !== null && this.stops > before) this.stop('Stopped from the POS');
    } else if (r && [401, 403, 404, 423].includes(r.status)) {
      this.rules = null; this.stop(r.status === 423 ? 'Stopped: the POS is shut down' : 'Stopped: not allowed on this computer');
    }
    this.check();
    return this.rules;
  }

  /** Every rule again while a job runs: still allowed, still answered, still inside its minutes. */
  check() {
    if (!this.job) return;
    const why = this.whyNot(this.job.part);
    if (why === 'no_answer') { this.stop('Stopped: no answer from the POS'); return; }
    if (why) { this.stop('Stopped: ' + why.replace(/_/g, ' ')); return; }
    const most = this.job.part === 'help' ? 30 : Math.min(30, Number(this.rules.job_minutes) || 0);
    if (this.now() - this.job.startedAt >= most * 60000) this.stop('Stopped: time is up');
  }

  every() { return this.job || (this.rules && this.rules.help_request) ? BUSY_ASK_MS : IDLE_ASK_MS; }

  // ---- the record ------------------------------------------------------------
  /** One line: what happened, never what was typed or shown. Kept encrypted on this computer until the POS has it. */
  write(part, words, site) {
    this.lines.push({ id: crypto.randomUUID(), part, words: String(words).slice(0, 300), site: site ? String(site).slice(0, 120) : null, at: new Date(this.now()).toISOString() });
    this.lines = this.lines.slice(-500); this.keep();
  }
  keep() { this.client.state.computerLines = this.lines; this.client.save(); }
  async send() {
    while (this.lines.length) {
      let r; try { r = await this.client.call('POST', '/api/v1/desktop/computer/log', { lines: this.lines.slice(0, 50) }, true, ANSWER_MS); } catch (e) { return false; }
      const kept = r.status === 200 && r.json && Array.isArray(r.json.kept) ? new Set(r.json.kept) : null;
      if (!kept || !kept.size) return false;
      this.lines = this.lines.filter(l => !kept.has(l.id)); this.keep();
    }
    return true;
  }
}
module.exports = { Computer, PARTS, SILENCE_MS };
