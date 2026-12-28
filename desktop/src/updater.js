'use strict';
// The app updating itself. It asks its own POS, fetches the file from that same POS, and runs it only when the size and
// SHA-256 are the ones the POS named, checked again just before it runs. Never an older version.
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const MAX_BYTES = 400 * 1024 * 1024;

function newer(a, b) {
  const n = v => (/^\d{1,3}\.\d{1,3}\.\d{1,4}$/.test(String(v)) ? String(v).split('.').map(Number) : null);
  const x = n(a), y = n(b); if (!x || !y) return false;
  for (let i = 0; i < 3; i++) if (x[i] !== y[i]) return x[i] > y[i];
  return false;
}
function sha256(file) {
  return new Promise((ok, bad) => { const h = crypto.createHash('sha256'); fs.createReadStream(file).on('data', d => h.update(d)).on('end', () => ok(h.digest('hex'))).on('error', bad); });
}

class Updater {
  /** @param {object} o client, version, platform, dir (own folder for the file), fetch, run(file) starts the installer */
  constructor(o) {
    Object.assign(this, { fetch: globalThis.fetch }, o);
    this.state = o.platform === 'win32' ? 'none' : 'off'; this.found = null; this.busy = null;
    this.note = path.join(this.dir, 'update.json');
    try { // a file fetched earlier and not used yet
      const n = JSON.parse(fs.readFileSync(this.note, 'utf8'));
      if (newer(n.version, this.version) && n.tries < 2 && fs.existsSync(this.file(n))) { this.found = n; if (this.state !== 'off') this.state = 'ready'; } else this.clear();
    } catch (e) { /* nothing waiting */ }
  }
  file(n) { return path.join(this.dir, 'RepairAccessTill-' + n.version + '.exe'); }
  clear() { this.found = null; fs.rmSync(this.dir, { recursive: true, force: true }); }

  check() {
    if (this.state === 'off') return Promise.resolve(this.state);
    if (!this.busy) this.busy = this.look().catch(() => { this.state = this.found ? 'ready' : 'failed'; }).finally(() => { this.busy = null; });
    return this.busy.then(() => this.state);
  }
  async look() {
    if (!this.found) this.state = 'checking';
    const r = await this.client.call('GET', '/api/v1/desktop/update?platform=' + this.platform + '&version=' + this.version);
    if (r.status !== 200 || !r.json) throw new Error('no answer');
    const u = r.json;
    if (!u.newer) { if (this.found) this.clear(); this.state = 'none'; return; } // taken off the POS: not used here either
    if (this.found && this.found.version === u.version && this.found.sha256 === u.sha256) { this.state = 'ready'; return; }
    if (!newer(u.version, this.version) || !/^[0-9a-f]{64}$/.test(u.sha256) || !(u.bytes > 0 && u.bytes <= MAX_BYTES)) throw new Error('not usable');
    if (new URL(u.url).origin !== new URL(this.client.baseUrl).origin) throw new Error('not from our POS');
    this.state = 'downloading'; this.clear(); fs.mkdirSync(this.dir, { recursive: true });
    const n = { version: u.version, sha256: u.sha256, bytes: u.bytes, tries: 0 }, part = this.file(n) + '.part';
    const g = await this.fetch(u.url, { redirect: 'error' });
    if (g.status !== 200 || !g.body) throw new Error('no file');
    const out = fs.openSync(part, 'w', 0o600), h = crypto.createHash('sha256'); let got = 0;
    try { for await (const c of g.body) { got += c.length; if (got > n.bytes) throw new Error('too long'); h.update(c); fs.writeSync(out, c); } } finally { fs.closeSync(out); }
    if (got !== n.bytes || h.digest('hex') !== n.sha256) { this.clear(); throw new Error('not the file the POS named'); }
    fs.renameSync(part, this.file(n)); fs.writeFileSync(this.note, JSON.stringify(n)); this.found = n; this.state = 'ready';
  }

  /** Runs the waiting installer. Two failed tries and the file is thrown away, so the app can never keep restarting. */
  async install(restart) {
    const n = this.found; if (this.state !== 'ready' || !n) return false;
    if (await sha256(this.file(n)).catch(() => '') !== n.sha256) { this.clear(); this.state = 'failed'; return false; }
    n.tries += 1; fs.writeFileSync(this.note, JSON.stringify(n));
    this.run(this.file(n), restart);
    return true;
  }
}
module.exports = { Updater, newer };
