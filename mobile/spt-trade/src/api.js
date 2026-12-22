// SPT's own server, the same addresses sptmanchester.co.uk uses. Nothing here talks to Repair Access.
import AsyncStorage from '@react-native-async-storage/async-storage';
import Constants from 'expo-constants';
import { useCallback, useEffect, useRef, useState } from 'react';
import * as secure from './secure';

const extra = (Constants.expoConfig && Constants.expoConfig.extra) || {};
export const site = extra.site || 'https://sptmanchester.co.uk';
export const stripeKey = extra.stripeKey || '';
const BASE = extra.api || 'https://backend.sptmanchester.co.uk/api';
let token = null, onSignedOut = () => {};
export const whenSignedOut = fn => { onSignedOut = fn; };

export class ApiError extends Error {
  constructor(status, body) {
    super((body && body.message) || (status === 0 ? 'Cannot reach SPT. Check your connection and try again.' : 'SPT could not do that (' + status + '). Please try again.'));
    this.status = status; this.body = body || {}; this.code = this.body.code;
  }
}

async function call(method, path, body, wait = 30000) {
  const headers = { Accept: 'application/json' };
  if (body) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = 'Bearer ' + token;
  const stop = new AbortController(), timer = setTimeout(() => stop.abort(), wait);
  let r, j = null;
  try {
    r = await fetch(BASE + path, { method, headers, body: body ? JSON.stringify(body) : undefined, signal: stop.signal });
    try { j = await r.json(); } catch (e) { /* empty body */ }
  } catch (e) { throw new ApiError(0); } finally { clearTimeout(timer); }
  if (r.status === 401 && token && !/^\/(website\/auth|user\/(verify|forgot|reset))/.test(path)) { await forget(); onSignedOut(); }
  if (!r.ok) throw new ApiError(r.status, j);
  return j;
}
const rows = j => (Array.isArray(j) ? j : (j && (j.data || j.orders)) || []);

// ---- Kept answers. SPT's server takes about a second for each list, so the app shows what it already has at once
// and then swaps in the newest answer. Prices and stock are always read again before paying.
const memory = {}, PRE = 'spt.kept.';
export async function kept(path) {
  if (memory[path]) return memory[path];
  try { const v = JSON.parse((await AsyncStorage.getItem(PRE + path)) || 'null'); if (v) memory[path] = v; return v; } catch (e) { return null; }
}
export async function load(path) {
  const data = rows(await call('GET', path));
  memory[path] = { at: Date.now(), data };
  AsyncStorage.setItem(PRE + path, JSON.stringify(memory[path])).catch(() => {});
  return data;
}

/** { data, loading, error, reload }: the kept answer first, then the newest. path null: nothing to load. */
export function useList(path) {
  const [s, set] = useState({ data: path && memory[path] ? memory[path].data : null, loading: true, error: null });
  const now = useRef(path);
  const reload = useCallback(async () => {
    now.current = path;
    if (!path) return set({ data: null, loading: false, error: null });
    const old = await kept(path);
    if (now.current !== path) return;
    set({ data: old ? old.data : null, loading: true, error: null });
    try { const data = await load(path); if (now.current === path) set({ data, loading: false, error: null }); }
    catch (e) { if (now.current === path) set({ data: old ? old.data : null, loading: false, error: e.message }); }
  }, [path]);
  useEffect(() => { reload(); return () => { now.current = undefined; }; }, [reload]);
  return { ...s, reload };
}

const q = o => Object.entries(o).filter(([, v]) => v).map(([k, v]) => k + '=' + encodeURIComponent(v)).join('&');
export const paths = {
  brands: category => '/website/catalog/brands?' + q({ category }),
  devices: (brand, category) => '/website/catalog/devices?' + q({ brand, category }),
  models: (device, category, brand) => '/website/catalog/models?' + q({ device, category, brand }),
  // One model at a time. Asking for every product at once takes SPT's server 12 to 18 seconds.
  products: (model, brand) => '/website/catalog/products?' + q({ brand, model }),
  accessoryGroups: '/website/catalog/accessory-categories',
  accessories: group => '/website/catalog/accessories/category/' + encodeURIComponent(group),
  delivery: '/delivery-types',
  orders: user => '/orders/user/' + encodeURIComponent(user),
};
export async function search(text) { const j = await call('GET', '/website/catalog/search/nav?' + q({ q: text.trim(), limit: 12 })); return (j && j.data) || { devices: [], models: [] }; }
/** The newest copy of one product: null when it is gone, undefined when SPT could not be reached. */
export async function fresh(product) {
  if (product.itemType === 'Accessory') return undefined; // SPT checks accessories itself at payment
  try { const j = await call('GET', '/website/catalog/products/' + product._id); return (j && j.data) || null; }
  catch (e) { return e.status === 404 ? null : undefined; }
}

// ---- Account
const TOKEN = 'spt_token', DEVICE = 'spt_device', USER = 'spt.user';
export async function forget() { token = null; await secure.del(TOKEN); await AsyncStorage.removeItem(USER); }
async function keep(r) { token = r.token; await secure.set(TOKEN, r.token); await AsyncStorage.setItem(USER, JSON.stringify(r.user)); return r.user; }
export async function restore() {
  token = await secure.get(TOKEN);
  if (!token) return null;
  try { return JSON.parse((await AsyncStorage.getItem(USER)) || 'null'); } catch (e) { return null; }
}
export async function me() { const j = await call('GET', '/user/me'); const u = (j && j.user) || null; if (u) await AsyncStorage.setItem(USER, JSON.stringify(u)); return u; }
async function deviceId() {
  let d = await secure.get(DEVICE);
  if (!d) { d = 'app-' + [...Array(32)].map(() => Math.floor(Math.random() * 16).toString(16)).join(''); await secure.set(DEVICE, d); }
  return d;
}
/** { user } signed in, { code: true } a code was emailed for this new phone, { verify: true } the email is not confirmed yet. */
export async function signIn(email, password) {
  let r;
  try { r = await call('POST', '/website/auth/login', { email: email.trim(), password, deviceId: await deviceId() }); }
  catch (e) { if (e.code === 'EMAIL_NOT_VERIFIED') return { verify: true }; throw e; }
  if (r && r.token && r.user) return { user: await keep(r) };
  if (r && r.requireDeviceVerification) return { code: true };
  if (r && r.code === 'EMAIL_NOT_VERIFIED') return { verify: true };
  throw new ApiError(400, { message: (r && r.message) || 'Sign-in did not work. Check your email and password.' });
}
export async function confirmPhone(email, otp) {
  const r = await call('POST', '/user/verify-device', { email: email.trim(), otp: otp.trim() });
  if (!r || !r.token) throw new ApiError(400, { message: (r && r.message) || 'That code did not work.' });
  return keep(r);
}
const must = async p => { const r = await p; if (r && r.success === false) throw new ApiError(400, r); return r || {}; };
export const register = async f => must(call('POST', '/user/register', { name: f.name.trim(), email: f.email.trim(), password: f.password, deviceId: await deviceId() }));
export const verifyEmail = (email, code) => must(call('POST', '/user/verify-email', { email: email.trim(), code: code.trim() }));
export const resendCode = email => must(call('POST', '/user/resend-verification-code', { email: email.trim() }));
export const forgot = email => must(call('POST', '/user/forgot-password', { email: email.trim() }));
export const resetCode = (email, code) => must(call('POST', '/user/verify-reset-code', { email: email.trim(), code: code.trim() }));
export const resetPassword = (email, resetToken, password) => must(call('POST', '/user/reset-password', { email: email.trim(), resetToken, password, confirmPassword: password }));
// SPT's server also sends to phones that give no Expo project, so this app can use its own.
export const alertsOn = async (expoPushToken, platform) => must(call('POST', '/push/register', { expoPushToken, platform, deviceId: await deviceId() }));
export const alertsUnlink = expoPushToken => must(call('POST', '/push/unlink', { expoPushToken }, 5000));
export const contact = f => must(call('POST', '/website/contact', f));

// ---- Paying: SPT's server works out the amount and starts the payment; the card goes straight to Stripe.
export const startPayment = (lines, deliveryAddress, deliveryTypeId) => call('POST', '/website/payments/create-intent', {
  items: lines.map(l => ({ productId: l.product._id, itemType: l.product.itemType === 'Accessory' ? 'Accessory' : 'Product', name: l.product.name, quantity: l.qty, image: (l.product.images || [])[0] })),
  deliveryAddress, deliveryTypeId }, 60000);
