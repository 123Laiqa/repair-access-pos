import { useSyncExternalStore } from 'react';
import { Platform } from 'react-native';
import { GROUP, OWNER, PAGES, loadPages } from './pages';
import { K, MORE, SELLS, has, setK, trade, TYPES, typeOf } from './kind';
import { DESK } from './desk.data';
import { CONN, CUSTOMERS, PRICES, PRODUCTS, STAFF, loadSample, priceTabs } from './sample';
import { layouts, ownLayout, paint, startPage, tabs } from './look';

// One made-up shop, shared by every screen, so a sale lowers the stock and a booking shows in Repairs.
// Screens read S and change it through act(), which redraws the app. Nothing here talks to a server.
export const newTill = () => ({ cart: [], cat: 'All', step: 'shop', pay: null, off: null, who: null, note: '', list: K.to === 'trade' ? 'trade' : 'shop' });
export const newBooking = () => ({ step: 0, d: 'iPhone 16', other: '', r: [], cust: 0, how: 'Shop drop off', tech: 'Jamie Cole' });
export const newBuyIn = () => ({ step: 0, m: 4, c: 0 });
export const S = {
  signedIn: true, stack: [{ p: 'ra.pos' }], sheet: null, toast: null, flash: {}, land: false,
  as: 'owner', branch: 0, till: newTill(), held: [], receipt: 10483, taken: 68745, sales: 14, book: newBooking(), dev: newBuyIn(), drive: true, price: { tab: priceTabs()[0][0], m: 0, list: 'shop', pl: 'w', ch: 'web' }, layout: 'dashboard',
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
// Does this kind of shop have the page at all? mayOpen adds what this person may open.
export const inShop = id => has(id, GROUP[id]);
export const mayOpen = id => {
  if (!inShop(id)) return false;
  if (S.as === 'owner' || !PAGES[id]) return true;
  if (PAGES[id].group === 'conn' && id !== 'ra.device-checks') return canConnect();
  return !OWNER.has(id);
};

// ---- moving around ---------------------------------------------------------------------
// In a browser the address carries the page (#ra.repairs) and the browser's Back button works like Android's.
const web = Platform.OS === 'web' && typeof window !== 'undefined';
// The address also remembers the kind of shop and the layout, so a reload or a sent link opens the same version.
const where = () => '?shop=' + (typeOf() ? typeOf().key : (K.dash ? 'parts' : 'mix') + '&sells=' + SELLS.filter(([k]) => K[k]).map(([k]) => k).join()) + (S.layout === ownLayout() ? '' : '&layout=' + S.layout) + (Object.keys(K.more).some(k => K.more[k]) ? '&more=' + (MORE.every(m => K.more[m[0]]) ? 'all' : Object.keys(K.more).filter(k => K.more[k]).join()) : '');
const plain = () => S.stack.map(x => ({ p: x.p, a: x.a }));
const mark = how => { if (web) try { window.history[how + 'State']({ stack: plain() }, '', where() + '#' + top().p.replace(/[^\w.:-]/g, '')); } catch (e) { /* some frames do not allow it */ } };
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
  paint(S.layout);
  if (!web) return;
  let id = ''; try { id = window.location.hash.slice(1); const q = new URLSearchParams(window.location.search), t = TYPES.find(x => x.key === q.get('shop')); if (t || q.get('more')) { const on = (q.get('more') || '').split(','), sells = (q.get('sells') || '').split(',').filter(x => SELLS.some(([k]) => k === x)); fit({ ...(t || TYPES[0]), ...(sells.length ? Object.fromEntries(SELLS.map(([k]) => [k, sells.includes(k) ? 1 : 0])) : {}), more: Object.fromEntries(MORE.map(m => [m[0], on[0] === 'all' || on.includes(m[0]) ? 1 : 0])) }); } if (q.get('layout')) { S.layout = q.get('layout'); paint(S.layout); } } catch (e) { /* as above */ }
  S.stack = [{ p: tabs(S.layout).some(t => t[0] === id) ? id : startPage(S.layout) }];
  mark('replace');
  if ((PAGES[id] || id === 'sellin') && S.stack[0].p !== id) { S.stack.push({ p: id }); mark('push'); }
  window.addEventListener('popstate', e => {
    if (!e.state || !e.state.stack) return;
    if (S.sheet) { S.sheet = null; mark('push'); } else { settle(); S.stack = e.state.stack.filter(x => inShop(x.p)); if (!S.stack.length) S.stack = [{ p: startPage(S.layout) }]; }
    redraw();
  });
}

// ---- the kind of shop and its layout ---------------------------------------------------
function fit(k) {
  const { dash } = K, same = dash && k.dash ? JSON.parse(JSON.stringify(DESK)) : null; setK(k); loadPages(); loadSample();
  if (same) Object.assign(DESK, same); // switching a tool on does not undo work on orders and approvals
  Object.assign(S, { till: newTill(), held: [], book: newBooking(), dev: newBuyIn(), price: { tab: priceTabs()[0][0], m: 0, list: K.to === 'trade' ? 'trade' : 'shop', pl: 'w', ch: 'web' }, df: {}, dq: {}, dpay: null, dper: null, flash: {}, on: {}, sq: '', pq: '', cq: '', q: '', roles: null, gok: false, taken: 68745, sales: 14 });
  if (dash !== K.dash || !tabsFit()) S.layout = ownLayout(); // each shop's account has its own layout
  paint(S.layout);
}
const tabsFit = () => layouts().some(l => l.key === S.layout);
export const setShop = k => { fit(k); if (!inShop(top().p)) S.stack = [{ p: startPage(S.layout) }]; else S.stack = S.stack.filter(x => inShop(x.p)); mark('replace'); };
export const setLayout = key => { S.layout = key; paint(key); S.sheet = null; mark('replace'); };
export const tradeList = () => trade() && (S.price.list === 'trade' || K.to === 'trade');

let timer;
export const say = t => { S.toast = t; clearTimeout(timer); timer = setTimeout(() => { S.toast = null; redraw(); }, 2800); };
export const sheet = (C, props) => { S.sheet = { C, props: props || {} }; };
export const shut = () => { S.sheet = null; };
export const isOn = (key, start) => S.on[key] ?? start;
export const flip = (key, start) => { S.on[key] = !isOn(key, start); };

export const PRICE_PAGE = { repairs: 'ra.grid.repairs', buy: 'ra.grid.devices', sell: 'ra.grid.devices', parts: 'ra.grid.parts', acc: 'ra.grid.accessories' };
export const openPrices = (t, pl) => { S.price = { ...S.price, tab: t, m: 0, ...(pl ? { pl } : {}) }; go(PRICE_PAGE[t]); };
// Which set of prices is on screen: a list and Web or App for a shop with its own app, or shop and trade prices.
export const priceKey = tab => tab + (K.dash && PRICES[tab + ':w:web'] ? `:${S.price.pl}:${S.price.ch}` : tradeList() && PRICES[tab + ':trade'] ? ':trade' : '');
export const openDrive = id => (S.drive ? go('doc', id) : go('ra.google-drive'));

export const list = id => PAGES[id].blocks.find(b => b.k === 'l');
export const priceOf = v => (v === 'q' ? 'Quote' : v === '' ? '' : '£' + (Number.isInteger(+v) ? v : (+v).toFixed(2)));
export const stockHere = p => p.q[S.branch];
export const addCustomer = (n, ph) => { const c = { id: CUSTOMERS.length, n, ph, v: 0, sp: '£0.00' }; CUSTOMERS.unshift(c); return c; };
export const customer = id => CUSTOMERS.find(c => c.id === id);
export { CUSTOMERS, PRICES, PRODUCTS, STAFF };
