// Bluetooth printing on Android and iPhone (19 Dec call). The bytes come from ./escpos.js and go to the printer over
// Bluetooth Low Energy (react-native-ble-plx). Expo Go and the web build have no Bluetooth, so they say so.
// Server switch RA_MOBILE_PRINTING decides whether the Printers screen and print buttons appear at all.
import { PermissionsAndroid, Platform } from 'react-native';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { receipt, repairTicket, zplLabel, tsplLabel } from './escpos';

const KEY = 'ra.printers.v1';
export const DEFAULTS = { receipt: null, label: null, labelLanguage: 'zpl', width: 32, drawerAfterCash: false };

let ble = null;
function manager() {
  if (ble) return ble;
  try { const { BleManager } = require('react-native-ble-plx'); ble = new BleManager(); return ble; } catch (e) { return null; }
}
export const available = () => Platform.OS !== 'web' && !!manager();

export async function settings() {
  try { return { ...DEFAULTS, ...JSON.parse((await AsyncStorage.getItem(KEY)) || '{}') }; } catch (e) { return { ...DEFAULTS }; }
}
export async function saveSettings(s) { await AsyncStorage.setItem(KEY, JSON.stringify({ ...DEFAULTS, ...s })); }

/** Android 12+ asks for "Nearby devices"; older Android needs location for Bluetooth scans. iPhone asks by itself. */
async function permitted() {
  if (Platform.OS !== 'android') return true;
  const P = PermissionsAndroid.PERMISSIONS;
  const want = Platform.Version >= 31 ? [P.BLUETOOTH_SCAN, P.BLUETOOTH_CONNECT] : [P.ACCESS_FINE_LOCATION];
  const res = await PermissionsAndroid.requestMultiple(want);
  return want.every(k => res[k] === PermissionsAndroid.RESULTS.GRANTED);
}

/** Look for Bluetooth printers nearby for a few seconds. onFound gets { id, name } for each named device. */
export async function scan(onFound, seconds = 8) {
  const m = manager();
  if (!m) throw new Error('Printing needs the full app with Bluetooth (not Expo Go or the web).');
  if (!(await permitted())) throw new Error('Allow Bluetooth ("Nearby devices") for this app in the phone settings.');
  const seen = new Set();
  m.startDeviceScan(null, null, (err, d) => {
    if (err || !d) return;
    const name = d.name || d.localName;
    if (name && !seen.has(d.id)) { seen.add(d.id); onFound({ id: d.id, name }); }
  });
  await new Promise(r => setTimeout(r, seconds * 1000));
  m.stopDeviceScan();
}

const b64 = bytes => { let s = ''; for (const x of bytes) s += String.fromCharCode(x); return globalThis.btoa(s); };

/** Writes bytes to the first writable characteristic of the printer, in small chunks most printers accept. */
export async function send(deviceId, bytes, chunk = 180) {
  const m = manager();
  if (!m) throw new Error('Printing needs the full app with Bluetooth. Print from the POS for now.');
  if (!(await permitted())) throw new Error('Allow Bluetooth ("Nearby devices") for this app in the phone settings.');
  const d = await m.connectToDevice(deviceId, { timeout: 10000 });
  try {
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
  } finally { await d.cancelConnection().catch(() => {}); }
}

const enc = s => Uint8Array.from([...s].map(ch => ch.charCodeAt(0) & 0xff));
const need = (p, what) => { if (!p) throw new Error('Choose a ' + what + ' printer under Account › Printers.'); return p.id; };

export async function printReceipt(r, { cash = false } = {}) {
  const s = await settings();
  return send(need(s.receipt, 'receipt'), receipt(r, { width: s.width, drawer: cash && s.drawerAfterCash }));
}
export async function printRepairTicket(t) { const s = await settings(); return send(need(s.receipt, 'receipt'), repairTicket(t, { width: s.width })); }
export async function printLabel(l, copies = 1) {
  const s = await settings();
  return send(need(s.label, 'label'), enc(s.labelLanguage === 'tspl' ? tsplLabel(l, { copies }) : zplLabel(l, { copies })));
}
export async function openDrawer() {
  const s = await settings();
  return send(need(s.receipt, 'receipt'), Uint8Array.from([0x1b, 0x70, 0, 25, 250]));
}
export async function testPrint(shop) {
  return printReceipt({ shop, lines: [{ name: 'Test print', qty: 1, total_pence: 0 }], total_pence: 0, at: new Date().toLocaleString('en-GB'), footer: 'Repair Access printer test' });
}
