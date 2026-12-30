// Staff API client. The token is kept in the phone's secure storage (Keychain / Keystore).
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';
import Constants from 'expo-constants';

const mem = {};
const store = Platform.OS === 'web'
  ? { get: async k => mem[k] ?? null, set: async (k, v) => { mem[k] = v; }, del: async k => { delete mem[k]; } }
  : { get: k => SecureStore.getItemAsync(k), set: (k, v) => SecureStore.setItemAsync(k, v), del: k => SecureStore.deleteItemAsync(k) };

export const defaultServer = (Constants.expoConfig && Constants.expoConfig.extra && Constants.expoConfig.extra.serverUrl) || '';
// This version has Eva and the microphone on Android, and says so; the server shows her to no version that doesn't (RA_MOBILE_ANDROID_EVA_SHOPS).
const WITH_EVA = Platform.OS === 'android' ? { 'X-RA-App': 'eva' } : {};
// Only the private iPhone test build says which build it is (app-builds.yml puts it in). Android never sends it, whatever the file says.
const build = Platform.OS === 'ios' && Constants.expoConfig?.extra?.build === 'iphone-test' ? { build: 'iphone-test' } : {};
let server = null, token = null;

export async function restore() {
  server = (await store.get('server')) || defaultServer;
  token = await store.get('token');
  return { server, signedIn: !!token };
}
export async function setServer(url) {
  const u = String(url || '').trim().replace(/\/+$/, '');
  if (!/^https?:\/\/[^/]+/.test(u)) throw new Error('Enter the POS address, starting https://');
  server = u; await store.set('server', u);
}
export const getServer = () => server;

export class ApiError extends Error {
  constructor(status, body) { super((body && (body.message || first(body.errors))) || 'Something went wrong (' + status + ').'); this.status = status; this.body = body || {}; }
}
const first = errors => errors && Object.values(errors)[0] && Object.values(errors)[0][0];

async function call(method, path, body) {
  if (!server) throw new ApiError(0, { message: 'Set the POS address first.' });
  const headers = { Accept: 'application/json', ...WITH_EVA };
  const form = typeof FormData !== 'undefined' && body instanceof FormData;
  if (body && !form) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = 'Bearer ' + token;
  let r;
  // No cookies: the POS pages shown inside the app have their own session, and it must not mix with this sign-in.
  try { r = await fetch(server + '/api/v1/staff' + path, { method, headers, credentials: 'omit', body: body ? (form ? body : JSON.stringify(body)) : undefined }); }
  catch (e) { throw new ApiError(0, { message: 'Cannot reach the POS. Check your connection.' }); }
  let json = null; try { json = await r.json(); } catch (e) { /* empty */ }
  if (r.status === 401 && token) { token = null; await store.del('token'); }
  if (!r.ok) throw new ApiError(r.status, json);
  return json;
}

export async function login(email, password, deviceName) {
  return call('POST', '/auth/login', { email, password, device_name: deviceName, platform: Platform.OS === 'ios' ? 'ios' : 'android', ...build });
}
const signedIn = async r => { token = r.token; await store.set('token', token); await store.del('view'); return r; };
export const verify = async (challenge, code) => signedIn(await call('POST', '/auth/mfa', { challenge_token: challenge, code }));
// A shop admin with no authenticator yet: uses one of their three skips (RA_MFA_SKIPS_ENABLED on the server).
export const skipSetup = async challenge => signedIn(await call('POST', '/auth/skip', { challenge_token: challenge }));
export async function logout() { try { await call('POST', '/auth/logout'); } finally { token = null; await store.del('token'); } }
export const context = () => call('GET', '/context');
export const chooseBranch = id => call('POST', '/context/branch', { branch_id: id });
export const home = () => call('GET', '/home');
export const repairs = (q, filter) => call('GET', '/repairs?' + new URLSearchParams({ q: q || '', filter: filter || 'active' }));
export const repair = id => call('GET', '/repairs/' + id);
export const setStatus = (id, status, note) => call('POST', '/repairs/' + id + '/status', { status, note: note || null });
export const stock = q => call('GET', '/stock?' + new URLSearchParams({ q }));
export const damagedStock = productId => call('GET', '/damaged-stock' + (productId ? '?product_id=' + productId : ''));
export const logDamagedStock = item => call('POST', '/damaged-stock', item);
export const pageHelp = () => call('GET', '/page-help');
export const answerPageHelp = (id, answer) => call('POST', '/page-help/' + id, { answer });
export const alwaysPageHelp = (place, on) => call('POST', '/page-help/always', { place, on });
export const sessions = () => call('GET', '/sessions');
export const revokeSession = id => call('POST', '/sessions/' + id + '/revoke');

// Admin phone app (One-go list 5). Each answers 404 until its server switch is on.
export const pushToken = (token, remove) => call('POST', '/push-token', { token, remove: !!remove });
export const syncSale = sale => call('POST', '/sales', sale);
export function uploadPhoto(productId, uri) {
  const f = new FormData();
  f.append('photo', { uri, name: 'photo.jpg', type: 'image/jpeg' });
  return call('POST', '/stock/' + productId + '/photo', f);
}

// Card readers and Tap to Pay (19 Dec call). 404 until RA_MOBILE_CARD_PAYMENTS and RA_STRIPE_TERMINAL are on.
export const cardSetup = () => call('GET', '/card/setup');
export const cardToken = terminalId => call('POST', '/card/token', { terminal_id: terminalId });
export const cardStart = (terminalId, amount, items) => call('POST', '/card/payments', { terminal_id: terminalId, amount, items });
export const cardStatus = id => call('GET', '/card/payments/' + id);
export const cardCancel = id => call('POST', '/card/payments/' + id + '/cancel');
export const cardSale = sale => call('POST', '/card/sales', sale);

// The full app (RA_MOBILE_FULL_APP): the kind of shop this login belongs to, and its Old dashboard. 404 while the switch is off.
export const setup = () => call('GET', '/setup');
export const desk = () => call('GET', '/desk');
export const deskPeople = (q, show, page) => call('GET', '/desk/people?' + new URLSearchParams({ q: q || '', show: show || '', page: page || 1 }));
export const deskPrices = (brand, device) => call('GET', '/desk/prices?' + new URLSearchParams({ brand: brand || '', device: device || '' }));
export const deskTicket = id => call('GET', '/desk/tickets/' + id);
export const deskList = (name, q, page) => call('GET', '/desk/list/' + name + '?' + new URLSearchParams({ q: q || '', page: page || 1 }));
export const deskDo = (action, id, body) => call('POST', '/desk/do/' + action + (id ? '/' + id : ''), body || {});

// The POS's own pages and Eva inside the app (RA_MOBILE_APP_PAGES_SHOPS). 404 while the switch is off.
export const pages = () => call('GET', '/pages');
export const webPass = to => call('POST', '/web-pass', { to });
// Classic view or AI view, remembered on this phone until someone signs in again.
export async function view(v) { if (v === undefined) return store.get('view'); return v ? store.set('view', v) : store.del('view'); }

// The phone trader's view (RA_MOBILE_TRADE_SHOPS): one job is one page or button of the shop's phone pages on the web. 404 while the switch is off.
export const trade = (job, q) => call('GET', '/trade/' + job + (q ? '?' + new URLSearchParams(Object.entries(q).filter(([, v]) => v !== undefined && v !== null && v !== '')) : ''));
export const tradeDo = (job, body) => call('POST', '/trade/' + job, body || {});
