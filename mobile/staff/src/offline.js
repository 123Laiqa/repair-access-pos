// Offline mode (One-go list 5): cash sales taken with no signal are kept on the phone and sent to the till when the
// phone is back online. Card payments are never taken offline. Each sale has its own id, so sending it twice is safe:
// the server records it once. Sales older than 72 hours are refused by the server and must be entered on the till.
import AsyncStorage from '@react-native-async-storage/async-storage';
import * as api from './api';

const KEY = 'ra.offline.sales.v1';

export function uuid() {
  const h = [...Array(32)].map(() => Math.floor(Math.random() * 16).toString(16));
  h[12] = '4'; h[16] = '89ab'[Math.floor(Math.random() * 4)];
  const s = h.join('');
  return `${s.slice(0, 8)}-${s.slice(8, 12)}-${s.slice(12, 16)}-${s.slice(16, 20)}-${s.slice(20)}`;
}

/** One basket line as the till wants it. */
export const line = i => ({ product_id: i.product_id, quantity: i.quantity, ...(i.serial && i.serial.trim() ? { serial: i.serial.trim() } : {}) });

export async function queued() {
  try { return JSON.parse((await AsyncStorage.getItem(KEY)) || '[]'); } catch (e) { return []; }
}
async function save(list) { await AsyncStorage.setItem(KEY, JSON.stringify(list)); }

/** Keep a cash sale on the phone. items: [{ product_id, name, quantity, price_pence }] */
export async function add(items, tenderedPence) {
  const sale = { id: uuid(), taken_at: new Date().toISOString(), tendered: (tenderedPence / 100).toFixed(2), items, error: null };
  await save([...(await queued()), sale]);
  return sale;
}

/** Send every kept sale. Stops at the first network failure; a sale the till refuses stays with its reason, also in `refused`. */
export async function syncAll() {
  const list = await queued();
  const left = [], refused = {}; let sent = 0, offline = false;
  for (const s of list) {
    if (offline) { left.push(s); continue; }
    try {
      await api.syncSale({ id: s.id, taken_at: s.taken_at, tendered: s.tendered, items: s.items.map(line) });
      sent++;
    } catch (e) {
      if (e.status === 0) { offline = true; left.push(s); }
      else { refused[s.id] = e.message; left.push({ ...s, error: e.message }); }
    }
  }
  await save(left);
  return { sent, left: left.length, offline, refused };
}

export async function discard(id) { await save((await queued()).filter(s => s.id !== id)); }
