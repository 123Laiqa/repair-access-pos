// CRM staff API client. The session token is kept in the phone's secure storage (Keychain / Keystore).
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';
import Constants from 'expo-constants';

const mem = {};
const store = Platform.OS === 'web'
  ? { get: async k => mem[k] ?? null, set: async (k, v) => { mem[k] = v; }, del: async k => { delete mem[k]; } }
  : { get: k => SecureStore.getItemAsync(k), set: (k, v) => SecureStore.setItemAsync(k, v), del: k => SecureStore.deleteItemAsync(k) };

export const defaultServer = (Constants.expoConfig && Constants.expoConfig.extra && Constants.expoConfig.extra.serverUrl) || '';
let server = null, token = null;

export async function restore() {
  server = (await store.get('server')) || defaultServer;
  token = await store.get('token');
  return { server, signedIn: !!token };
}
export async function setServer(url) {
  const u = String(url || '').trim().replace(/\/+$/, '');
  if (!/^https?:\/\/[^/]+/.test(u)) throw new Error('Enter the CRM address, starting https://');
  server = u; await store.set('server', u);
}

export class ApiError extends Error {
  constructor(status, body) { super((body && (body.message || first(body.errors))) || 'Something went wrong (' + status + ').'); this.status = status; this.body = body || {}; }
}
const first = errors => errors && Object.values(errors)[0] && Object.values(errors)[0][0];

async function call(method, path, body) {
  if (!server) throw new ApiError(0, { message: 'Set the CRM address first.' });
  const headers = { Accept: 'application/json' };
  if (body) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = 'Bearer ' + token;
  let r;
  try { r = await fetch(server + '/api/v1/staff' + path, { method, headers, body: body ? JSON.stringify(body) : undefined }); }
  catch (e) { throw new ApiError(0, { message: 'Cannot reach the CRM. Check your connection.' }); }
  let json = null; try { json = await r.json(); } catch (e) { /* empty */ }
  if (r.status === 401 && token) { token = null; await store.del('token'); }
  if (!r.ok) throw new ApiError(r.status, json);
  return json;
}

export const login = (email, password, deviceName) => call('POST', '/auth/login', { email, password, device_name: deviceName, platform: Platform.OS === 'ios' ? 'ios' : Platform.OS === 'web' ? 'web' : 'android' });
export async function verify(challenge, code) {
  const r = await call('POST', '/auth/mfa', { challenge, code });
  token = r.token; await store.set('token', token);
  return r;
}
export async function logout() { try { await call('POST', '/auth/logout'); } finally { token = null; await store.del('token'); } }
export const home = () => call('GET', '/home');
export const tasks = view => call('GET', '/tasks?view=' + encodeURIComponent(view));
export const task = id => call('GET', '/tasks/' + id);
export const taskAction = (id, action, extra) => call('POST', '/tasks/' + id + '/action', { action, ...(extra || {}) });
export const followUps = () => call('GET', '/follow-ups');
export const tickets = view => call('GET', '/tickets?view=' + encodeURIComponent(view));
export const ticket = id => call('GET', '/tickets/' + id);
export const ticketStatus = (id, status) => call('POST', '/tickets/' + id + '/status', { status });
export const ticketMessage = (id, body, visibility) => call('POST', '/tickets/' + id + '/messages', { body, visibility });
// Batch 2 (Dec 22): clients, new tickets, assignment, My day.
export const clients = q => call('GET', '/clients' + (q ? '?q=' + encodeURIComponent(q) : ''));
export const client = id => call('GET', '/clients/' + id);
export const clientNote = (id, summary, dueOn) => call('POST', '/clients/' + id + '/notes', { summary, due_on: dueOn || null });
export const ticketOptions = () => call('GET', '/ticket-options');
export const createTicket = data => call('POST', '/tickets', data);
export const assignTicket = (id, userId) => call('POST', '/tickets/' + id + '/assign', { assigned_user_id: userId });
export const myDay = date => call('GET', '/my-day' + (date ? '?date=' + encodeURIComponent(date) : ''));
export const checkIn = (blockId, data) => call('POST', '/my-day/blocks/' + blockId + '/check-in', data);
// One key per new-ticket form, so a double tap or a retry never makes two tickets.
export const newKey = () => 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, ch => { const r = Math.random() * 16 | 0; return (ch === 'x' ? r : (r & 3 | 8)).toString(16); });
// Batch 3 (Dec 22): leads and renewals (read), Ask AI, alerts, and links to web-only pages.
export const leads = (view, q) => call('GET', '/leads?view=' + encodeURIComponent(view) + (q ? '&q=' + encodeURIComponent(q) : ''));
export const lead = id => call('GET', '/leads/' + id);
export const renewals = days => call('GET', '/renewals?days=' + (days || 60));
export const aiChats = () => call('GET', '/ai/chats');
export const aiChat = id => call('GET', '/ai/chats/' + id);
export const aiAsk = (text, chat) => call('POST', '/ai/ask', { text, chat: chat || null });
export const alerts = cursor => call('GET', '/alerts' + (cursor ? '?' + Object.keys(cursor).map(k => 'after[' + encodeURIComponent(k) + ']=' + encodeURIComponent(cursor[k])).join('&') : ''));
export const alertSettings = () => call('GET', '/alert-settings');
export const saveAlertSettings = data => call('POST', '/alert-settings', data);
// The CRM website address for this sign-in, for sections that are still web-only.
export const webUrl = path => (server || '') + path;
