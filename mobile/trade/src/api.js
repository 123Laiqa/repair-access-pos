// Trade buyer API client. Signs in with the POS staff account (password, then the authenticator code) and keeps the
// token in the phone's secure storage (Keychain / Keystore). The standalone build is locked to its server and supplier.
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';
import { cfg } from './config';
import { assertSameOrigin, effectiveServer } from './lock';

const mem = {};
const store = Platform.OS === 'web'
  ? { get: async k => mem[k] ?? null, set: async (k, v) => { mem[k] = v; }, del: async k => { delete mem[k]; } }
  : { get: k => SecureStore.getItemAsync(k), set: (k, v) => SecureStore.setItemAsync(k, v), del: k => SecureStore.deleteItemAsync(k) };

export const locked = cfg.standalone;
export const defaultServer = cfg.serverUrl;
let server = null, token = null;

export async function restore() {
  try { server = effectiveServer({ locked, lockedServer: defaultServer, saved: locked ? null : await store.get('server') }); }
  catch (e) { server = ''; }
  token = await store.get('token');
  return { server, signedIn: !!token };
}
export async function setServer(url) {
  if (locked) return;
  const u = String(url || '').trim().replace(/\/+$/, '');
  if (!/^https:\/\/[^/]+$/.test(u)) throw new Error('Enter the Repair Access address, starting https://');
  server = u; await store.set('server', u);
}
export const getServer = () => server;

export class ApiError extends Error {
  constructor(status, body) { super((body && (body.message || first(body.errors))) || 'Something went wrong (' + status + ').'); this.status = status; this.body = body || {}; }
}
const first = errors => errors && Object.values(errors)[0] && Object.values(errors)[0][0];

async function call(method, path, body) {
  if (!server) throw new ApiError(0, { message: locked ? 'This build has no server set.' : 'Enter the Repair Access address first.' });
  const url = server + '/api/v1/staff' + path;
  if (locked) assertSameOrigin(url, defaultServer);
  const headers = { Accept: 'application/json' };
  if (body) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = 'Bearer ' + token;
  let r;
  try { r = await fetch(url, { method, headers, redirect: locked ? 'error' : 'follow', body: body ? JSON.stringify(body) : undefined }); }
  catch (e) { throw new ApiError(0, { message: 'Cannot reach the server. Check your connection.' }); }
  if (locked && r.url) { try { assertSameOrigin(r.url, defaultServer); } catch (e) { token = null; await store.del('token'); throw new ApiError(0, { message: e.message }); } }
  let json = null; try { json = await r.json(); } catch (e) { /* empty */ }
  if (r.status === 401 && token) { token = null; await store.del('token'); }
  if (!r.ok) throw new ApiError(r.status, json);
  return json;
}

export async function login(email, password, deviceName) {
  return call('POST', '/auth/login', { email, password, device_name: deviceName, platform: Platform.OS === 'ios' ? 'ios' : 'android' });
}
export async function verify(challenge, code) {
  const r = await call('POST', '/auth/mfa', { challenge_token: challenge, code });
  token = r.token; await store.set('token', token);
  return r;
}
export async function logout() { try { await call('POST', '/auth/logout'); } finally { token = null; await store.del('token'); } }
export const context = () => call('GET', '/context');

const sup = id => (locked ? cfg.supplierId : id);
export const suppliers = () => call('GET', '/trade/suppliers');
export const catalogue = (supplier, q) => call('GET', '/trade/catalogue?' + new URLSearchParams({ supplier: String(sup(supplier)), q: q || '' }));
export const placeOrder = body => call('POST', '/trade/orders', { ...body, supplier: sup(body.supplier) });
export const orders = () => call('GET', '/trade/orders' + (locked ? '?supplier=' + cfg.supplierId : ''));
export const cancelOrder = id => call('POST', '/trade/orders/' + id + '/cancel');

export function requestKey() {
  const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
  let s = ''; for (let i = 0; i < 40; i++) s += a[(Math.random() * a.length) | 0];
  return s;
}
