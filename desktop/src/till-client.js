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
  }

  // ---- encrypted state -------------------------------------------------
  load() {
    const empty = { enrolSecret: null, pairingCode: null, token: null, session: null, catalogue: null, outbox: [], results: [], lastSyncAt: null, stopped: null };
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

  async call(method, url, body, auth = true) {
    const headers = { Accept: 'application/json' };
    if (body) headers['Content-Type'] = 'application/json';
    if (auth && this.state.token) headers.Authorization = 'Bearer ' + this.state.token;
    const r = await this.fetch(this.baseUrl + url, { method, headers, body: body ? JSON.stringify(body) : undefined });
    let json = null; try { json = await r.json(); } catch (e) { /* empty body */ }
    return { status: r.status, json };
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
    this.state.session = r.json; this.state.stopped = null; this.save();
    return { ok: true, session: r.json };
  }
  async refreshCatalogue() {
    const r = await this.call('GET', '/api/v1/desktop/catalogue');
    if (this.handleStop(r) || r.status !== 200) return false;
    this.state.catalogue = r.json; this.save();
    return true;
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
    const items = lines.map(l => {
      const p = (this.state.catalogue && this.state.catalogue.products || []).find(x => x.id === l.productId);
      if (!p || !p.offline_sellable) throw new Error('This item cannot be sold offline.');
      return { product_id: p.id, quantity: l.quantity, unit_pence: p.price_pence };
    });
    return this.queue('cash_sale', { staff_user_id: staffUserId, items, tendered_pence: tenderedPence });
  }
  queueRepair(staffUserId, intake) {
    return this.queue('repair_intake', Object.assign({ staff_user_id: staffUserId }, intake));
  }

  /** Sends the outbox in order. Records stay queued until the server answers them. */
  async sync() {
    if (!this.state.outbox.length) return this.checkIn();
    const batch = this.state.outbox.slice(0, 50);
    const r = await this.call('POST', '/api/v1/desktop/sync', { records: batch });
    if (this.handleStop(r)) return { ok: false, stopped: this.state.stopped, held: this.state.outbox.length };
    if (r.status !== 200) return { ok: false, offline: true, held: this.state.outbox.length };
    const answered = new Set(r.json.results.map(x => x.client_uuid));
    this.state.outbox = this.state.outbox.filter(x => !answered.has(x.client_uuid));
    this.state.results = this.state.results.concat(r.json.results).slice(-200);
    this.state.session = r.json.session; this.state.lastSyncAt = this.now().toISOString(); this.save();
    return { ok: true, results: r.json.results };
  }
}

module.exports = { TillClient };
