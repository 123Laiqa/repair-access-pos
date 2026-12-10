// Customer API client. Sessions use the server's cookie (kept by the phone's native cookie store);
// every write sends the session's CSRF token, which is refreshed after sign-in and sign-out.
import { cfg, locked } from './config';

let server = cfg.serverUrl.replace(/\/+$/, '');
let csrf = null;
export const getServer = () => server;
export function setServer(url) {
  const u = String(url || '').trim().replace(/\/+$/, '');
  if (!/^https?:\/\/[^/]+/.test(u)) throw new Error('Enter the shop server address, starting https://');
  server = u; csrf = null;
}

export class ApiError extends Error {
  constructor(status, body) { super((body && (body.message || first(body.errors))) || (status === 0 ? 'Cannot reach the shop. Check your connection.' : 'Something went wrong (' + status + ').')); this.status = status; this.body = body || {}; }
}
const first = errors => errors && Object.values(errors)[0] && Object.values(errors)[0][0];

const accountBase = () => (locked ? '/sellers/' + cfg.seller + '/account' : '/account');

async function raw(method, path, body) {
  if (!server) throw new ApiError(0, { message: 'This build has no shop server set.' });
  const headers = { Accept: 'application/json' };
  if (body) headers['Content-Type'] = 'application/json';
  if (method !== 'GET' && csrf) headers['X-CSRF-TOKEN'] = csrf;
  let r;
  try { r = await fetch(server + '/api/v1/market' + path, { method, headers, credentials: 'include', body: body ? JSON.stringify(body) : undefined }); }
  catch (e) { throw new ApiError(0); }
  let json = null; try { json = await r.json(); } catch (e) { /* empty */ }
  return { r, json };
}

async function call(method, path, body) {
  if (method !== 'GET' && !csrf) await session();
  let { r, json } = await raw(method, path, body);
  if (r.status === 419) { await session(); ({ r, json } = await raw(method, path, body)); } // session rotated: refresh the token once
  if (!r.ok) throw new ApiError(r.status, json);
  return json;
}

export async function session() {
  const { r, json } = await raw('GET', accountBase() + '/session');
  if (!r.ok) throw new ApiError(r.status, json);
  csrf = json.csrf;
  return json;
}
export const sendCode = email => call('POST', accountBase() + '/code', { email });
export async function verifyCode(code) { const r = await call('POST', accountBase() + '/verify', { code }); await session(); return r; }
export async function signOut() { try { await call('POST', accountBase() + '/logout'); } finally { await session().catch(() => {}); } }
export const myOrders = () => (locked ? call('GET', '/sellers/' + cfg.seller + '/account/history').then(r => ({ orders: r.requests })) : call('GET', '/account/orders'));

export const sellers = q => call('GET', '/sellers' + (q ? '?q=' + encodeURIComponent(q) : ''));
export const search = q => call('GET', '/search?q=' + encodeURIComponent(q));
export const seller = slug => call('GET', '/sellers/' + slug);
export const catalogue = slug => call('GET', '/sellers/' + slug + '/catalogue');
export const submit = (slug, body) => call('POST', '/sellers/' + slug + '/requests', body);
export const status = (slug, ref) => call('GET', '/sellers/' + slug + '/requests/' + ref);

export function uuid() {
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, ch => { const r = (Math.random() * 16) | 0; return (ch === 'x' ? r : (r & 0x3) | 0x8).toString(16); });
}
