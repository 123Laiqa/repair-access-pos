'use strict';
// Repair Access desktop till client (internal prototype, Q-DSK-2/3).
// Talks to /api/v1/desktop/*, keeps an encrypted local outbox and enforces the
// offline window the server granted at the last check-in. No card payments,
// refunds or IMEI devices offline: those stay online-only in the POS itself.
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

class TillClient {
  /**
   * @param {object} o
   * @param {string} o.baseUrl   POS address, e.g. https://pos.example.test
   * @param {string} o.storeDir  folder for the encrypted state file
   * @param {Buffer} o.key       32-byte key; the Electron shell keeps it in the OS keychain (safeStorage)
   * @param {Function} [o.fetch] fetch implementation (defaults to global fetch)
   * @param {Function} [o.now]   clock, for tests
   */
  constructor(o) {
    if (!o || !o.baseUrl || !o.storeDir || !Buffer.isBuffer(o.key) || o.key.length !== 32) throw new Error('baseUrl, storeDir and a 32-byte key are required');
    this.baseUrl = o.baseUrl.replace(/\/+$/, '');
    this.file = path.join(o.storeDir, 'till-state.bin');
    this.key = o.key;
    this.fetch = o.fetch || globalThis.fetch;
    this.now = o.now || (() => new Date());
    this.state = this.load();
    this.active = null; // the member of staff signed in with their PIN; never written to disk
    this.idleMs = o.idleMs || 10 * 60 * 1000;
  }

  // ---- encrypted state -------------------------------------------------
  load() {
    const empty = { enrolSecret: null, pairingCode: null, token: null, session: null, catalogue: null, outbox: [], results: [], lastSyncAt: null, stopped: null,
      pinFails: {}, pinFailsTotal: 0 };
    if (!fs.existsSync(this.file)) return empty;
    const raw = fs.readFileSync(this.file);
    const iv = raw.subarray(0, 12), tag = raw.subarray(12, 28), body = raw.subarray(28);
    const d = crypto.createDecipheriv('aes-256-gcm', this.key, iv); d.setAuthTag(tag);
    return Object.assign(empty, JSON.parse(Buffer.concat([d.update(body), d.final()]).toString('utf8')));
  }
  save() {
    fs.mkdirSync(path.dirname(this.file), { recursive: true });
    const iv = crypto.randomBytes(12), c = crypto.createCipheriv('aes-256-gcm', this.key, iv);
    const body = Buffer.concat([c.update(JSON.stringify(this.state), 'utf8'), c.final()]);
    const tmp = this.file + '.tmp';
    fs.writeFileSync(tmp, Buffer.concat([iv, c.getAuthTag(), body]), { mode: 0o600 });
    fs.renameSync(tmp, this.file); // durable replace: a crash never leaves half a file
  }

  async call(method, url, body, auth = true, waitMs = 0) {
    const headers = { Accept: 'application/json' };
    if (body) headers['Content-Type'] = 'application/json';
    if (auth && this.state.token) headers.Authorization = 'Bearer ' + this.state.token;
    const r = await this.fetch(this.baseUrl + url, Object.assign({ method, headers, body: body ? JSON.stringify(body) : undefined }, waitMs ? { signal: AbortSignal.timeout(waitMs) } : {}));
    let json = null; try { json = await r.json(); } catch (e) { /* empty body */ }
    return { status: r.status, json };
  }

  /** Bytes, not a form: one encrypted picture for screen help, or none. */
  async raw(url, body, signal) {
    const r = await this.fetch(this.baseUrl + url, { method: 'POST', signal, body: body || undefined,
      headers: { Accept: 'application/json', 'Content-Type': 'application/octet-stream', Authorization: 'Bearer ' + this.state.token } });
    await r.arrayBuffer().catch(() => {}); // read to the end, so the connection can be used again
    return { status: r.status };
  }

  // ---- enrolment ---------------------------------------------------------
  async enrol(name, platform) {
    const r = await this.call('POST', '/api/v1/desktop/enrol', { name, platform }, false);
    if (r.status !== 201) throw new Error('Enrolment failed (' + r.status + ')');
    this.state.enrolSecret = r.json.enrol_secret; this.state.pairingCode = r.json.pairing_code; this.save();
    return r.json.pairing_code; // shown on screen for an owner or manager to approve
  }
  async claim() {
    const r = await this.call('POST', '/api/v1/desktop/enrol/claim', { enrol_secret: this.state.enrolSecret }, false);
    if (r.status === 202) return 'pending';
    if (r.status === 200 && r.json.device_token) {
      this.state.token = r.json.device_token; this.state.enrolSecret = null; this.state.pairingCode = null; this.save();
      return 'active';
    }
    return r.json && r.json.status || 'failed';
  }

  // ---- online checks -------------------------------------------------------
  handleStop(r) {
    if (r.status === 401 || r.status === 423 || r.status === 403) {
      this.state.stopped = r.status === 423 ? 'locked' : (r.json && r.json.error) || 'unauthorized';
      if (r.status === 401) this.state.token = null; // removed till: forget the credential
      this.state.session = null; this.save();
      return true;
    }
    return false;
  }
  async checkIn() {
    const r = await this.call('GET', '/api/v1/desktop/session');
    if (this.handleStop(r)) return { ok: false, stopped: this.state.stopped };
    if (r.status !== 200) return { ok: false, offline: true };
    this.state.session = r.json; this.state.stopped = null; this.state.pinFailsTotal = 0; this.save();
    if (this.active && !this.roster().some(x => x.user_id === this.active.user_id)) this.active = null; // PIN cleared or staff archived
    return { ok: true, session: r.json };
  }
  async refreshCatalogue() {
    const r = await this.call('GET', '/api/v1/desktop/catalogue');
    if (this.handleStop(r) || r.status !== 200) return false;
    this.state.catalogue = r.json; this.save();
    return true;
  }

  // ---- offline staff PIN (Q-DSK-4) ----------------------------------------------
  /** Staff of this till's branch who have set a PIN, from the last check-in. */
  roster() { return (this.state.session && this.state.session.staff) || []; }
  staffList() { return this.roster().map(x => ({ user_id: x.user_id, name: x.name, role: x.role, locked_until: this.lockedUntil(x.user_id) })); }
  lockedUntil(userId) {
    const f = this.state.pinFails[userId];
    return f && f.until && new Date(f.until) > this.now() ? f.until : null;
  }
  /**
   * Checks a PIN against the verifier the server sent (PBKDF2-SHA256), entirely offline.
   * Five wrong tries lock that person for 15 minutes; ten in total stop PIN sign-in until the till reconnects.
   */
  async signIn(userId, pin) {
    if (this.state.stopped) throw new Error('This till is stopped (' + this.state.stopped + ').');
    if (this.state.pinFailsTotal >= 10) throw new Error('Too many wrong PINs on this till. Reconnect it to the internet to continue.');
    const who = this.roster().find(x => x.user_id === userId);
    if (!who) throw new Error('This person has not set a till PIN, or is not at this branch.');
    if (this.lockedUntil(userId)) throw new Error('Too many wrong PINs. Try again after ' + new Date(this.lockedUntil(userId)).toLocaleTimeString() + '.');
    if (!/^[0-9]{6}$/.test(String(pin))) throw new Error('Enter your six-digit PIN.');
    const derived = await new Promise((ok, bad) => crypto.pbkdf2(String(pin), Buffer.from(who.salt, 'hex'), who.iterations, 32, 'sha256', (e, k) => e ? bad(e) : ok(k)));
    const good = crypto.timingSafeEqual(derived, Buffer.from(who.verifier, 'hex'));
    if (!good) {
      const f = this.state.pinFails[userId] || { count: 0, until: null };
      f.count += 1; this.state.pinFailsTotal += 1;
      if (f.count >= 5) { f.until = new Date(this.now().getTime() + 15 * 60 * 1000).toISOString(); f.count = 0; }
      this.state.pinFails[userId] = f; this.save();
      throw new Error('That PIN is not correct.');
    }
    delete this.state.pinFails[userId]; this.save();
    this.active = { user_id: who.user_id, name: who.name, role: who.role, pin_version: who.version, lastAt: this.now().getTime() };
    return { user_id: who.user_id, name: who.name, role: who.role };
  }
  signOut() { this.active = null; }
  /** The signed-in member of staff, or null after 10 minutes without activity. */
  current() {
    if (this.active && this.now().getTime() - this.active.lastAt > this.idleMs) this.active = null;
    return this.active;
  }
  requireStaff(staffUserId) {
    const a = this.current();
    if (!a) throw new Error('Sign in with your till PIN first.');
    if (staffUserId != null && staffUserId !== a.user_id) throw new Error('Work can only be recorded under the person signed in.');
    a.lastAt = this.now().getTime();
    return a;
  }

  // ---- offline work ----------------------------------------------------------
  /** Whether new offline work may be recorded right now (Q-DSK-2). */
  canWorkOffline() {
    if (this.state.stopped || !this.state.session) return false;
    return this.now() <= new Date(this.state.session.offline_until);
  }
  status() {
    return { stopped: this.state.stopped, offlineUntil: this.state.session && this.state.session.offline_until,
      canWorkOffline: this.canWorkOffline(), pending: this.state.outbox.length, lastSyncAt: this.state.lastSyncAt,
      branch: this.state.session && this.state.session.branch_name, till: this.state.session && this.state.session.name,
      staff: this.current() ? { user_id: this.active.user_id, name: this.active.name } : null, pinStopped: this.state.pinFailsTotal >= 10,
      needsReview: this.state.results.filter(x => x.status === 'needs_review').length,
      rejected: this.state.results.filter(x => x.status === 'rejected' || x.status === 'conflict').length };
  }
  queue(kind, payload) {
    if (!this.canWorkOffline()) throw new Error(this.state.stopped ? 'This till is stopped (' + this.state.stopped + ').' : 'The offline window has ended. Reconnect to continue.');
    const rec = { client_uuid: crypto.randomUUID(), kind, created_offline_at: this.now().toISOString(), payload };
    this.state.outbox.push(rec); this.save();
    return rec.client_uuid;
  }
  queueCashSale(staffUserId, lines, tenderedPence) {
    if (!this.canWorkOffline()) return this.queue('cash_sale', {});
    const who = this.requireStaff(staffUserId);
    if (!lines.length) throw new Error('Add at least one item.');
    const items = lines.map(l => {
      const p = (this.state.catalogue && this.state.catalogue.products || []).find(x => x.id === l.productId);
      if (!p || !p.offline_sellable) throw new Error('This item cannot be sold offline.');
      return { product_id: p.id, quantity: l.quantity, unit_pence: p.price_pence };
    });
    const total = items.reduce((t, i) => t + i.unit_pence * i.quantity, 0);
    if (tenderedPence != null && tenderedPence < total) throw new Error('The cash taken is less than the total.');
    return this.queue('cash_sale', { staff_user_id: who.user_id, pin_version: who.pin_version, items, tendered_pence: tenderedPence });
  }
  queueRepair(staffUserId, intake) {
    if (!this.canWorkOffline()) return this.queue('repair_intake', {});
    const who = this.requireStaff(staffUserId);
    const c = intake.customer || {};
    if (!intake.customer_id && !(c.name && c.phone)) throw new Error('Enter the customer name and phone.');
    if (!intake.device_model || !intake.fault) throw new Error('Enter the device model and the fault.');
    return this.queue('repair_intake', Object.assign({}, intake, { staff_user_id: who.user_id, pin_version: who.pin_version }));
  }
  /** Recent records and what the server said about each, newest first, for the till's queue screen. */
  history() {
    const done = new Map(this.state.results.map(r => [r.client_uuid, r]));
    const pending = this.state.outbox.map(r => ({ client_uuid: r.client_uuid, kind: r.kind, at: r.created_offline_at, status: 'waiting' }));
    const sent = (this.state.sent || []).map(r => Object.assign({}, r, done.get(r.client_uuid) || {}));
    return pending.concat(sent).sort((a, b) => (a.at < b.at ? 1 : -1)).slice(0, 100);
  }

  /** Sends the outbox in order. Records stay queued until the server answers them. */
  async sync() {
    if (!this.state.outbox.length) return this.checkIn();
    const batch = this.state.outbox.slice(0, 50);
    const r = await this.call('POST', '/api/v1/desktop/sync', { records: batch });
    if (this.handleStop(r)) return { ok: false, stopped: this.state.stopped, held: this.state.outbox.length };
    if (r.status !== 200) return { ok: false, offline: true, held: this.state.outbox.length };
    const answered = new Set(r.json.results.map(x => x.client_uuid));
    this.state.sent = (this.state.sent || []).concat(batch.filter(x => answered.has(x.client_uuid))
      .map(x => ({ client_uuid: x.client_uuid, kind: x.kind, at: x.created_offline_at }))).slice(-200);
    this.state.outbox = this.state.outbox.filter(x => !answered.has(x.client_uuid));
    this.state.results = this.state.results.concat(r.json.results).slice(-200);
    this.state.session = r.json.session; this.state.lastSyncAt = this.now().toISOString(); this.save();
    return { ok: true, results: r.json.results };
  }
}

module.exports = { TillClient };
