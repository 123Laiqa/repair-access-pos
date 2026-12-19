'use strict';
// Repair Access desktop till: INTERNAL TEST BUILD. Unsigned; not for public distribution (Q-DSK-1).
// Online it shows the POS web app. When the POS cannot be reached it switches to the local till screen,
// where staff sign in with their own till PIN and record cash sales and repair bookings into the encrypted outbox.
const { app, BrowserWindow, ipcMain, safeStorage, Menu, shell } = require('electron');
const path = require('path');
const fs = require('fs');
const crypto = require('crypto');
const { TillClient } = require('./src/till-client');
const devices = require('./src/devices');

const pkg = require('./package.json');
let win, client, mode = 'starting', config;

function configFile() { return path.join(app.getPath('userData'), 'config.json'); }
function loadConfig() {
  const fallback = { serverUrl: process.env.RA_POS_URL || pkg.raServerUrl || '' };
  try { return Object.assign(fallback, JSON.parse(fs.readFileSync(configFile(), 'utf8'))); } catch (e) { return fallback; }
}
function saveConfig() { fs.writeFileSync(configFile(), JSON.stringify(config, null, 2)); }

function storageKey() {
  // The state key is generated once and kept encrypted by the OS keychain (DPAPI on Windows, Keychain on macOS).
  const file = path.join(app.getPath('userData'), 'till-key.bin');
  const usable = safeStorage.isEncryptionAvailable();
  if (fs.existsSync(file)) {
    const raw = fs.readFileSync(file);
    return Buffer.from(usable ? safeStorage.decryptString(raw) : raw.toString('utf8'), 'base64');
  }
  const key = crypto.randomBytes(32);
  fs.writeFileSync(file, usable ? safeStorage.encryptString(key.toString('base64')) : key.toString('base64'), { mode: 0o600 });
  return key;
}

function makeClient() {
  client = config.serverUrl ? new TillClient({ baseUrl: config.serverUrl, storeDir: app.getPath('userData'), key: storageKey() }) : null;
}

function showTill(hash) { mode = 'till'; return win.loadFile(path.join(__dirname, 'ui', 'till.html'), { hash: hash || '' }); }

async function showOnlineOrOffline() {
  if (!client || !client.state.token) return showTill('setup');
  const check = await client.checkIn().catch(() => ({ ok: false, offline: true }));
  if (check.ok) {
    await client.refreshCatalogue().catch(() => {});
    await syncAll();
    mode = 'pos';
    return win.loadURL(config.serverUrl.replace(/\/+$/, '') + '/pos').catch(() => showTill());
  }
  return showTill();
}

async function syncAll() {
  if (!client || !client.state.token) return null;
  let r = null;
  for (let i = 0; i < 20; i++) { // 50 records per call
    r = await client.sync().catch(() => ({ ok: false, offline: true }));
    if (!r.ok || !client.state.outbox.length) break;
  }
  return r;
}

function buildMenu() {
  const template = [
    ...(process.platform === 'darwin' ? [{ role: 'appMenu' }] : []),
    { label: 'Till', submenu: [
      { label: 'Offline till screen', accelerator: 'CmdOrCtrl+Shift+O', click: () => showTill() },
      { label: 'Open POS (online)', accelerator: 'CmdOrCtrl+Shift+P', click: () => showOnlineOrOffline() },
      { label: 'Send queued work now', click: () => syncAll() },
      { label: 'Printers and cash drawer…', click: () => { mode = 'till'; win.loadFile(path.join(__dirname, 'ui', 'printers.html')); } },
      { type: 'separator' },
      { role: 'reload' }, { role: 'toggleDevTools', visible: !app.isPackaged }, { type: 'separator' }, { role: 'quit' },
    ] },
    { role: 'editMenu' },
  ];
  Menu.setApplicationMenu(Menu.buildFromTemplate(template));
}

app.whenReady().then(async () => {
  config = loadConfig();
  makeClient();
  win = new BrowserWindow({ width: 1280, height: 860, minWidth: 1024, minHeight: 700, title: 'Repair Access Till',
    webPreferences: { preload: path.join(__dirname, 'preload.js'), contextIsolation: true, sandbox: true, nodeIntegration: false } });
  // Links that leave the POS open in the normal browser; the till window only shows the POS or the local screen.
  win.webContents.setWindowOpenHandler(({ url }) => { if (/^https?:/.test(url)) shell.openExternal(url); return { action: 'deny' }; });
  win.webContents.on('will-navigate', (e, url) => {
    const allowed = url.startsWith('file:') || (config.serverUrl && new URL(url).origin === new URL(config.serverUrl).origin);
    if (!allowed) { e.preventDefault(); shell.openExternal(url); }
  });
  win.webContents.on('did-fail-load', (_e, code, _d, url, isMain) => { if (isMain && mode === 'pos' && code !== -3) showTill(); });
  buildMenu();

  const h = (name, fn) => ipcMain.handle('till:' + name, async (e, ...args) => {
    if (!e.senderFrame || !e.senderFrame.url.startsWith('file:')) throw new Error('Not allowed.'); // only the local till screen
    return fn(...args);
  });
  h('status', () => Object.assign(client ? client.status() : {}, { configured: !!(client && client.state.token), serverUrl: config.serverUrl,
    pairingCode: client && client.state.pairingCode, version: pkg.version }));
  h('setup', async (serverUrl, name) => {
    const u = new URL(String(serverUrl).trim());
    if (!/^https?:$/.test(u.protocol)) throw new Error('Enter the POS address, starting https://');
    config.serverUrl = u.origin; saveConfig(); makeClient();
    return client.enrol(String(name || 'Till').slice(0, 80), process.platform === 'darwin' ? 'macOS' : process.platform === 'win32' ? 'Windows' : process.platform);
  });
  h('claim', async () => { const r = await client.claim(); if (r === 'active') { await client.checkIn(); await client.refreshCatalogue(); } return r; });
  h('staff', () => client.staffList());
  h('signIn', (id, pin) => client.signIn(Number(id), String(pin)));
  h('signOut', () => client.signOut());
  h('catalogue', () => ((client.state.catalogue && client.state.catalogue.products) || []).filter(p => p.offline_sellable));
  h('sale', (lines, tendered) => client.queueCashSale(null, lines, tendered == null ? null : Number(tendered)));
  h('repair', intake => client.queueRepair(null, intake));
  h('history', () => client.history());
  h('sync', async () => { const r = await syncAll(); return r && r.ok ? 'sent' : (r && r.stopped) ? 'stopped' : 'offline'; });
  h('openPos', () => showOnlineOrOffline());

  // ---- printers and cash drawer (src/devices.js) ----
  const settings = () => devices.normaliseSettings(config.devices);
  h('printers', () => win.webContents.getPrintersAsync());
  h('deviceSettings', () => settings());
  h('saveDeviceSettings', s => { config.devices = devices.normaliseSettings(s); saveConfig(); return config.devices; });
  h('testPrint', printer => printHtml(printer, '<pre style="font:14px monospace">Repair Access\nTest receipt\n' + new Date().toLocaleString('en-GB') + '</pre>'));
  h('testDrawer', (printer, pin) => devices.printRaw(printer, devices.drawerBytes(Number(pin))));
  // Calls from POS pages: only from the till's own POS address, and only while printing is on for this till.
  const fromPos = e => {
    try { return !!(config.serverUrl && e.senderFrame && new URL(e.senderFrame.url).origin === new URL(config.serverUrl).origin); } catch (x) { return false; }
  };
  ipcMain.handle('device:saleCompleted', async (e, sale) => {
    if (!fromPos(e)) throw new Error('Not allowed.');
    const done = [];
    for (const step of devices.afterSale(config.devices, sale && typeof sale === 'object' ? { receipt_path: String(sale.receipt_path || ''), cash: sale.cash === true } : null)) {
      try {
        if (step.action === 'printUrl') await printUrl(step.printer, config.serverUrl.replace(/\/+$/, '') + step.path);
        if (step.action === 'drawer') await devices.printRaw(step.printer, devices.drawerBytes(step.pin));
        done.push(step.action);
      } catch (err) { done.push(step.action + ':failed'); }
    }
    return done;
  });
  ipcMain.handle('device:printLabels', async e => {
    if (!fromPos(e) || !/^\/pos\/labels(\/print)?$/.test(new URL(e.senderFrame.url).pathname)) throw new Error('Not allowed.');
    const s = settings();
    if (!s.enabled || !s.labelPrinter) return 'no_printer';
    await new Promise((res, rej) => e.sender.print({ silent: true, deviceName: s.labelPrinter, printBackground: true, margins: { marginType: 'none' } },
      (ok, why) => (ok ? res() : rej(new Error(why || 'Printing failed')))));
    return 'printed';
  });

  await showOnlineOrOffline();
  setInterval(() => { if (client && client.state.token) syncAll(); }, 30000);
});
app.on('window-all-closed', () => app.quit());

/** Silent print of a POS page (the receipt) in a hidden window that shares the till's signed-in session. */
function printUrl(printer, url) {
  return new Promise((resolve, reject) => {
    const w = new BrowserWindow({ show: false, webPreferences: { session: win.webContents.session, contextIsolation: true, sandbox: true, nodeIntegration: false } });
    const done = err => { if (!w.isDestroyed()) w.close(); err ? reject(err) : resolve(true); };
    w.webContents.once('did-finish-load', () => w.webContents.print({ silent: true, deviceName: printer, printBackground: true, margins: { marginType: 'none' } },
      (ok, why) => done(ok ? null : new Error(why || 'Printing failed'))));
    w.webContents.once('did-fail-load', () => done(new Error('Could not open the receipt.')));
    w.loadURL(url);
  });
}

function printHtml(printer, html) {
  return new Promise((resolve, reject) => {
    const w = new BrowserWindow({ show: false, webPreferences: { contextIsolation: true, sandbox: true, nodeIntegration: false, javascript: false } });
    const done = err => { if (!w.isDestroyed()) w.close(); err ? reject(err) : resolve(true); };
    w.webContents.once('did-finish-load', () => w.webContents.print({ silent: true, deviceName: printer }, (ok, why) => done(ok ? null : new Error(why || 'Printing failed'))));
    w.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
  });
}
