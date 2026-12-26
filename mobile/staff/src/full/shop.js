import { useSyncExternalStore } from 'react';
import { Platform } from 'react-native';
import { OWNER, PAGES } from './pages';
import { CONN, CUSTOMERS, PRICES, PRODUCTS, STAFF } from './sample';

// One made-up shop, shared by every screen, so a sale lowers the stock and a booking shows in Repairs.
// Screens read S and change it through act(), which redraws the app. Nothing here talks to a server.
export const newTill = () => ({ cart: [], cat: 'All', step: 'shop', pay: null, off: null, who: null, note: '' });
export const newBooking = () => ({ step: 0, d: 'iPhone 16', other: '', r: [], cust: 0, how: 'Shop drop off', tech: 'Jamie Cole' });
export const newBuyIn = () => ({ step: 0, m: 4, c: 0 });
export const S = {
  signedIn: true, stack: [{ p: 'ra.pos' }], sheet: null, toast: null, flash: {}, land: false,
  as: 'owner', branch: 0, till: newTill(), held: [], receipt: 10483, taken: 68745, sales: 14, book: newBooking(), dev: newBuyIn(), drive: true, price: { tab: 'repairs', m: 0 },
  conn: Object.fromEntries(CONN.flatMap(g => g[1]).map(c => [c[0], !!c[3]])), on: {}, clock: false,
};
export const BRANCHES = ['High Street', 'Market Hall'];

let version = 0; const watchers = new Set();
const watch = f => { watchers.add(f); return () => watchers.delete(f); };
export const redraw = () => { version++; watchers.forEach(f => f()); };
export const useShop = () => useSyncExternalStore(watch, () => version, () => version);
export const act = f => (...a) => { f(...a); redraw(); };

export const top = () => S.stack[S.stack.length - 1];
export const who = () => (S.as === 'owner' ? 'Sam Taylor' : 'Alex Reed');
export const canConnect = () => S.as === 'owner' || STAFF[0].on;
export const mayOpen = id => {
  if (S.as === 'owner' || !PAGES[id]) return true;
  if (PAGES[id].group === 'conn' && id !== 'ra.device-checks') return canConnect();
  return !OWNER.has(id);
};

// ---- moving around ---------------------------------------------------------------------
// In a browser the address carries the page (#ra.repairs) and the browser's Back button works like Android's.
const web = Platform.OS === 'web' && typeof window !== 'undefined';
const plain = () => S.stack.map(x => ({ p: x.p, a: x.a }));
const mark = how => { if (web) try { window.history[how + 'State']({ stack: plain() }, '', '#' + top().p.replace(/[^\w.:-]/g, '')); } catch (e) { /* some frames do not allow it */ } };
const settle = () => { S.sheet = null; S.flash = {}; };

export const go = (p, a) => {
  settle();
  if (p === 'ra.checkout' && S.till.step === 'done') S.till = newTill();
  if (p === 'sellin' && S.dev.step === 4) S.dev = newBuyIn();
  const t = top(); if (t.p === p && t.a === a) return;
  S.stack.push({ p, a }); mark('push');
};
// Swaps the page on top for another, so Back does not return to it.
export const replace = (p, a) => { settle(); S.stack[S.stack.length - 1] = { p, a }; mark('replace'); };
export const tab = p => { settle(); S.stack = [{ p }]; mark('push'); };
export const back = () => {
  if (S.sheet) { S.sheet = null; return true; }
  if (S.stack.length < 2) return false;
  settle();
  let same = false; try { same = web && window.history.state && JSON.stringify(window.history.state.stack) === JSON.stringify(plain()); } catch (e) { /* as above */ }
  if (same) window.history.back(); else S.stack.pop();
  return true;
};
export function startAddress() {
  if (!web) return;
  let id = ''; try { id = window.location.hash.slice(1); } catch (e) { /* as above */ }
  if (['ra.pos', 'ra.repairs', 'deal', 'ra.products', 'ra.all-pages'].includes(id)) S.stack = [{ p: id }];
  mark('replace');
  if ((PAGES[id] || id === 'sellin') && S.stack[0].p !== id) { S.stack.push({ p: id }); mark('push'); }
  window.addEventListener('popstate', e => {
    if (!e.state || !e.state.stack) return;
    if (S.sheet) { S.sheet = null; mark('push'); } else { settle(); S.stack = e.state.stack; }
    redraw();
  });
}

let timer;
export const say = t => { S.toast = t; clearTimeout(timer); timer = setTimeout(() => { S.toast = null; redraw(); }, 2800); };
export const sheet = (C, props) => { S.sheet = { C, props: props || {} }; };
export const shut = () => { S.sheet = null; };
export const isOn = (key, start) => S.on[key] ?? start;
export const flip = (key, start) => { S.on[key] = !isOn(key, start); };

export const openPrices = t => { S.price = { tab: t, m: 0 }; go(t === 'repairs' ? 'ra.grid.repairs' : t === 'acc' ? 'ra.grid.accessories' : 'ra.grid.devices'); };
export const openDrive = id => (S.drive ? go('doc', id) : go('ra.google-drive'));

export const list = id => PAGES[id].blocks.find(b => b.k === 'l');
export const priceOf = v => (v === 'q' ? 'Quote' : v === '' ? '' : '£' + v);
export const stockHere = p => p.q[S.branch];
export const addCustomer = (n, ph) => { const c = { id: CUSTOMERS.length, n, ph, v: 0, sp: '£0.00' }; CUSTOMERS.unshift(c); return c; };
export const customer = id => CUSTOMERS.find(c => c.id === id);
export { CUSTOMERS, PRICES, PRODUCTS, STAFF };
