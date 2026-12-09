'use strict';
// INTERNAL PROTOTYPE shell. Unsigned; not built or distributed (Q-DSK-1 not approved).
// Online it simply shows the POS web app. When the POS cannot be reached it shows the
// local offline screen, which records cash sales and repair intake into the encrypted outbox.
const { app, BrowserWindow, ipcMain, safeStorage } = require('electron');
const path = require('path');
const fs = require('fs');
const crypto = require('crypto');
const { TillClient } = require('./src/till-client');

const POS_URL = process.env.RA_POS_URL || 'http://127.0.0.1:8099';
let win, client;

function storageKey() {
  // The state key is generated once and kept encrypted by the OS keychain via safeStorage.
  const file = path.join(app.getPath('userData'), 'till-key.bin');
  if (fs.existsSync(file)) return Buffer.from(safeStorage.decryptString(fs.readFileSync(file)), 'base64');
  const key = crypto.randomBytes(32);
  fs.writeFileSync(file, safeStorage.encryptString(key.toString('base64')), { mode: 0o600 });
  return key;
}

async function showOnlineOrOffline() {
  const check = await client.checkIn().catch(() => ({ ok: false, offline: true }));
  if (check.ok) { await client.refreshCatalogue(); await client.sync(); return win.loadURL(POS_URL + '/pos'); }
  return win.loadFile(path.join(__dirname, 'offline.html'));
}

app.whenReady().then(async () => {
  client = new TillClient({ baseUrl: POS_URL, storeDir: app.getPath('userData'), key: storageKey() });
  win = new BrowserWindow({ width: 1280, height: 860, webPreferences: { preload: path.join(__dirname, 'preload.js'), contextIsolation: true, sandbox: true } });
  ipcMain.handle('till:status', () => client.status());
  ipcMain.handle('till:enrol', (_e, name) => client.enrol(name, process.platform));
  ipcMain.handle('till:claim', () => client.claim());
  ipcMain.handle('till:catalogue', () => (client.state.catalogue && client.state.catalogue.products || []).filter(p => p.offline_sellable));
  ipcMain.handle('till:sale', (_e, staff, lines, tendered) => client.queueCashSale(staff, lines, tendered));
  ipcMain.handle('till:repair', (_e, staff, intake) => client.queueRepair(staff, intake));
  ipcMain.handle('till:retry', () => showOnlineOrOffline());
  if (!client.state.token) return win.loadFile(path.join(__dirname, 'offline.html'), { hash: 'enrol' });
  await showOnlineOrOffline();
  setInterval(() => client.sync().catch(() => {}), 60000);
});
app.on('window-all-closed', () => app.quit());
