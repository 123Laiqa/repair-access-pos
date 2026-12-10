// Super Admin API client (read-only). The session token is kept in the phone's secure storage.
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';
import Constants from 'expo-constants';

const mem = {};
const store = Platform.OS === 'web'
  ? { get: async k => mem[k] ?? null, set: async (k, v) => { mem[k] = v; }, del: async k => { delete mem[k]; } }
  : { get: k => SecureStore.getItemAsync(k), set: (k, v) => SecureStore.setItemAsync(k, v), del: k => SecureStore.deleteItemAsync(k) };
const defaultServer = (Constants.expoConfig && Constants.expoConfig.extra && Constants.expoConfig.extra.serverUrl) || '';
let server = null, token = null;

export async function restore() { server = (await store.get('server')) || defaultServer; token = await store.get('token'); return { server, signedIn: !!token }; }
export async function setServer(url) {
  const u = String(url || '').trim().replace(/\/+$/, '');
  if (!/^https?:\/\/[^/]+/.test(u)) throw new Error('Enter the POS address, starting https://');
  server = u; await store.set('server', u);
}
export class ApiError extends Error {
  constructor(status, body) { super((body && (body.message || first(body.errors))) || 'Something went wrong (' + status + ').'); this.status = status; this.body = body || {}; }
}
const first = errors => errors && Object.values(errors)[0] && Object.values(errors)[0][0];
async function call(method, path, body) {
  if (!server) throw new ApiError(0, { message: 'Set the POS address first.' });
  const headers = { Accept: 'application/json' };
  if (body) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = 'Bearer ' + token;
  let r;
  try { r = await fetch(server + '/api/v1/admin-app' + path, { method, headers, body: body ? JSON.stringify(body) : undefined }); }
  catch (e) { throw new ApiError(0, { message: 'Cannot reach the POS. Check your connection.' }); }
  let json = null; try { json = await r.json(); } catch (e) { /* empty */ }
  if (r.status === 401 && token) { token = null; await store.del('token'); }
  if (!r.ok) throw new ApiError(r.status, json);
  return json;
}
export const login = (email, password, device) => call('POST', '/auth/login', { email, password, device_name: device, platform: Platform.OS === 'ios' ? 'ios' : Platform.OS === 'web' ? 'web' : 'android' });
export async function verify(challenge, code) { const r = await call('POST', '/auth/mfa', { challenge_token: challenge, code }); token = r.token; await store.set('token', token); return r; }
export async function logout() { try { await call('POST', '/auth/logout'); } finally { token = null; await store.del('token'); } }
export const me = () => call('GET', '/me');
export const shops = (q, status) => call('GET', '/shops?' + new URLSearchParams({ q: q || '', status: status || 'all' }));
export const shop = id => call('GET', '/shops/' + id);
