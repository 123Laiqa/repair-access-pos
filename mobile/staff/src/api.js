// Staff API client. The token is kept in the phone's secure storage (Keychain / Keystore).
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';
import Constants from 'expo-constants';
import { assertSameOrigin, effectiveServer } from './lock';

const mem = {};
const store = Platform.OS === 'web'
  ? { get: async k => mem[k] ?? null, set: async (k, v) => { mem[k] = v; }, del: async k => { delete mem[k]; } }
  : { get: k => SecureStore.getItemAsync(k), set: (k, v) => SecureStore.setItemAsync(k, v), del: k => SecureStore.deleteItemAsync(k) };

const extra = (Constants.expoConfig && Constants.expoConfig.extra) || {};
export const defaultServer = extra.serverUrl || '';
export const locked = extra.locked === true;
// The staging build keeps its token under its own key and never reads the pilot app's saved address or session.
const K = locked ? { server: 'staging_server_unused', token: 'staging_token' } : { server: 'server', token: 'token' };
let server = null, token = null;

export async function restore() {
  server = effectiveServer({ locked, lockedServer: defaultServer, saved: locked ? null : await store.get(K.server) });
  token = await store.get(K.token);
  return { server, signedIn: !!token, locked };
}
export async function setServer(url) {
  if (locked) return; // fixed at build time
  const u = String(url || '').trim().replace(/\/+$/, '');
  if (!/^https?:\/\/[^/]+/.test(u)) throw new Error('Enter the POS address, starting https://');
  server = u; await store.set(K.server, u);
}
export const getServer = () => server;

export class ApiError extends Error {
  constructor(status, body) { super((body && (body.message || first(body.errors))) || 'Something went wrong (' + status + ').'); this.status = status; this.body = body || {}; }
}
const first = errors => errors && Object.values(errors)[0] && Object.values(errors)[0][0];

async function call(method, path, body) {
  if (!server) throw new ApiError(0, { message: 'Set the POS address first.' });
  const headers = { Accept: 'application/json' };
  if (body) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = 'Bearer ' + token;
  const url = server + '/api/v1/staff' + path;
  if (locked) assertSameOrigin(url, defaultServer);
  let r;
  try { r = await fetch(url, { method, headers, redirect: locked ? 'error' : 'follow', body: body ? JSON.stringify(body) : undefined }); }
  catch (e) { throw new ApiError(0, { message: locked ? 'Cannot reach the staging POS. Check your connection.' : 'Cannot reach the POS. Check your connection.' }); }
  // Fail closed if the answer came from anywhere else (a redirect followed by the platform).
  if (locked && r.url) { try { assertSameOrigin(r.url, defaultServer); } catch (e) { token = null; await store.del(K.token); throw new ApiError(0, { message: e.message }); } }
  let json = null; try { json = await r.json(); } catch (e) { /* empty */ }
  if (r.status === 401 && token) { token = null; await store.del(K.token); }
  if (!r.ok) throw new ApiError(r.status, json);
  return json;
}

export async function login(email, password, deviceName) {
  const r = await call('POST', '/auth/login', { email, password, device_name: deviceName, platform: Platform.OS === 'ios' ? 'ios' : 'android' });
  // The staging fixture account (authenticator off on staging only) gets its session straight away.
  if (r && r.token) { token = r.token; await store.set(K.token, token); }
  return r;
}
export async function verify(challenge, code) {
  const r = await call('POST', '/auth/mfa', { challenge_token: challenge, code });
  token = r.token; await store.set(K.token, token);
  return r;
}
export async function logout() { try { await call('POST', '/auth/logout'); } finally { token = null; await store.del(K.token); } }
export const context = () => call('GET', '/context');
export const chooseBranch = id => call('POST', '/context/branch', { branch_id: id });
export const home = () => call('GET', '/home');
export const repairs = (q, filter) => call('GET', '/repairs?' + new URLSearchParams({ q: q || '', filter: filter || 'active' }));
export const repair = id => call('GET', '/repairs/' + id);
export const setStatus = (id, status, note) => call('POST', '/repairs/' + id + '/status', { status, note: note || null });
export const stock = q => call('GET', '/stock?' + new URLSearchParams({ q }));
export const sessions = () => call('GET', '/sessions');
export const revokeSession = id => call('POST', '/sessions/' + id + '/revoke');
