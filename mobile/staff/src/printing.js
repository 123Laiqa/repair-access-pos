// Bluetooth printing (One-go list 5). The bytes come from ./escpos.js. Sending them needs the app built with the
// Bluetooth module (react-native-ble-plx); the Expo Go and web builds cannot reach Bluetooth, so they say so.
import { receipt, repairTicket, zplLabel, tsplLabel } from './escpos';

let ble = null;
function manager() {
  if (ble) return ble;
  try { const { BleManager } = require('react-native-ble-plx'); ble = new BleManager(); return ble; } catch (e) { return null; }
}
export const available = () => !!manager();

const b64 = bytes => { let s = ''; for (const x of bytes) s += String.fromCharCode(x); return globalThis.btoa(s); };

/** Writes bytes to the first writable characteristic of a paired printer, in small chunks most printers accept. */
export async function send(deviceId, bytes, chunk = 180) {
  const m = manager();
  if (!m) throw new Error('Printing needs the full app with Bluetooth. Print from the web POS for now.');
  const d = await m.connectToDevice(deviceId);
  await d.discoverAllServicesAndCharacteristics();
  let target = null;
  for (const s of await d.services()) {
    for (const ch of await s.characteristics()) if (ch.isWritableWithoutResponse || ch.isWritableWithResponse) { target = ch; break; }
    if (target) break;
  }
  if (!target) throw new Error('This printer does not accept data over Bluetooth Low Energy.');
  for (let i = 0; i < bytes.length; i += chunk) {
    const part = b64(bytes.slice(i, i + chunk));
    if (target.isWritableWithoutResponse) await target.writeWithoutResponse(part); else await target.writeWithResponse(part);
  }
  await d.cancelConnection();
}

const enc = s => Uint8Array.from([...s].map(ch => ch.charCodeAt(0) & 0xff));
export const printReceipt = (id, r, o) => send(id, receipt(r, o));
export const printRepairTicket = (id, t, o) => send(id, repairTicket(t, o));
export const printLabel = (id, l, lang = 'zpl', o) => send(id, enc(lang === 'tspl' ? tsplLabel(l, o) : zplLabel(l, o)));
