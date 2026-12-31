'use strict';
// Repair Access desktop till: INTERNAL TEST BUILD. Unsigned; not for public distribution (Q-DSK-1).
// Online it shows the POS web app. When the POS cannot be reached it switches to the local till screen,
// where staff sign in with their own till PIN and record cash sales and repair bookings into the encrypted outbox.
const { app, BrowserWindow, dialog, ipcMain, safeStorage, Menu, shell, session } = require('electron');
const { spawn } = require('child_process');
const path = require('path');
const fs = require('fs');
const crypto = require('crypto');
const { TillClient } = require('./src/till-client');
const devices = require('./src/devices');
const { Computer } = require('./src/computer');
const { ScreenHelp } = require('./src/screen-help');
const { HelpWindows } = require('./src/help-windows');
const { Updater } = require('./src/updater');

const pkg = require('./package.json');
let win, client, computer, help, windows, updater, mode = 'starting', config, windowsEnding = false, leaving = false;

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
  if (computer) computer.stop('Stopped: the app was set up again');
  computer = client ? new Computer({ client, version: app.getVersion() }) : null;
  help = client ? makeHelp() : null;
  updater = client ? new Updater({ client, version: app.getVersion(), platform: app.isPackaged || process.env.RA_TEST_UPDATES ? process.platform : 'dev', dir: path.join(app.getPath('userData'), 'updates'),
    run: (file, restart) => { spawn(file, ['/S', '--updated', ...(restart ? ['--force-run'] : [])], { detached: true, stdio: 'ignore' }).unref(); } }) : null;
}

// ---- Eva and screen help (src/computer.js), and the app updating itself (src/updater.js) ----
const paired = () => !!(client && client.state.token);
/** What the This computer page may know: no names, no keys. */
function computerNow() {
  const s = client && client.state.session;
  return { id: s ? s.device_id : null, version: app.getVersion(), update: updater ? updater.state : 'off', newer: updater && updater.found ? updater.found.version : null, running: computer && computer.job ? computer.job.part : null };
}
function stopEverything(why) { if (help) help.cancel(); const was = computer ? computer.stop(why) : false; if (paired()) computer.send(); return was; }
let watching = false, again = false, watchTimer;
async function watch() {
  clearTimeout(watchTimer);
  if (watching) { again = true; return; }
  watching = true; again = false;
  try { if (paired()) { const rules = await computer.ask(); if (help) help.onRules(rules).catch(() => {}); await computer.send(); } } catch (e) { /* tried again below */ }
  watching = false; watchTimer = setTimeout(watch, again ? 0 : computer ? computer.every() : 60000);
}
/** Screen help (src/screen-help.js): the box, the red bar and the capture all belong to this process. */
function makeHelp() {
  const c = client, pc = computer;
  if (!windows) windows = new HelpWindows({ win: () => win, serverUrl: () => config.serverUrl,
    onBar: word => { if (word === 'stop') { stopEverything('You pressed Stop sharing'); windows.hide(); } else if (help) help.pause(word === 'pause'); }, onLost: () => stopEverything('Stopped: the red bar was closed') });
  return new ScreenHelp({ client: c, computer: pc, bar: windows, ask: i => windows.ask(i), closeAsk: () => windows.closeAsk(), capture: l => windows.capture(l),
    // Asked with the POS sign-in of this window. A page could read the same answer, but it is no use without this till's own key.
    who: async id => {
      try {
        const till = c.state.session && c.state.session.device_id;
        const r = await win.webContents.session.fetch(config.serverUrl.replace(/\/+$/, '') + '/pos/this-computer/' + till + '/help/' + id + '/who', { credentials: 'include', redirect: 'error', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(8000) });
        const j = r.status === 200 ? await r.json() : null; return j && j.proof ? j : null;
      } catch (e) { return null; }
    },
    say: words => { dialog.showMessageBox(win, { type: 'info', title: 'Repair Access Till', message: words, buttons: ['OK'], noLink: true }); } });
}
async function checkUpdate() { if (paired()) await updater.check(); return computerNow(); }
async function installUpdate(restart) {
  if (!updater || computer.job) return false;
  const v = updater.found && updater.found.version;
  if (!await updater.install(restart)) return false;
  computer.write('app', 'Started putting in version ' + v + '.');
  leaving = true; app.quit(); return true;
}
/** A new version fetched last time: asked once when the app opens, before anybody is selling. */
async function offerUpdate() {
  if (!updater || updater.state !== 'ready') return false;
  const { response } = await dialog.showMessageBox(win, { type: 'question', title: 'Repair Access Till', message: 'A new version is ready', detail: 'The app closes, updates to ' + updater.found.version + ' and opens again.', buttons: ['Update now', 'Later'], defaultId: 0, cancelId: 1, noLink: true });
  return response === 0 && installUpdate(true);
}
function openComputer() {
  const c = computerNow();
  if (!paired() || !c.id || !(client.state.session.computer || (computer && computer.rules))) {
    return dialog.showMessageBox(win, { type: 'info', title: 'This computer', message: paired() ? "This page isn't on for your shop yet." : 'Set up this till first.', buttons: ['OK'], noLink: true });
  }
  mode = 'pos'; return win.loadURL(config.serverUrl.replace(/\/+$/, '') + '/pos/this-computer/' + c.id).catch(notOpened);
}

/** A page that did not open: the local till screen, unless somebody simply went to another page first. */
const notOpened = e => (e && e.code === 'ERR_ABORTED' ? null : showTill());
function showTill(hash) { mode = 'till'; return win.loadFile(path.join(__dirname, 'ui', 'till.html'), { hash: hash || '' }); }

async function showOnlineOrOffline() {
  if (!client || !client.state.token) return showTill('setup');
  const check = await client.checkIn().catch(() => ({ ok: false, offline: true }));
  if (check.ok) {
    await client.refreshCatalogue().catch(() => {});
    await syncAll();
    mode = 'pos';
    return win.loadURL(config.serverUrl.replace(/\/+$/, '') + '/pos').catch(notOpened);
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
      { label: 'This computer', accelerator: 'CmdOrCtrl+Shift+E', click: () => openComputer() },
      { label: 'Stop Eva and screen help', accelerator: 'CmdOrCtrl+Shift+S', click: () => stopEverything('You pressed Stop') },
      { label: 'Check for a new version', click: async () => {
        const c = await checkUpdate();
        if (c.update === 'ready') { offerUpdate(); return; }
        dialog.showMessageBox(win, { type: 'info', title: 'Repair Access Till', message: c.update === 'failed' ? 'Could not check just now.' : c.update === 'off' ? 'New versions come from the Desktop tills page on this computer.' : 'This is the newest version.', detail: 'Version ' + c.version, buttons: ['OK'], noLink: true });
      } },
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
  const outside = url => { if (/^(https?|mailto|tel):/i.test(url)) shell.openExternal(url); };
  win.webContents.setWindowOpenHandler(({ url }) => { outside(url); return { action: 'deny' }; });
  win.webContents.on('will-attach-webview', e => e.preventDefault());
  // Microphone, camera and the like: only for the POS itself, and only the ones its pages use.
  const pos = url => { try { return !!config.serverUrl && new URL(url).origin === new URL(config.serverUrl).origin; } catch (e) { return false; } };
  // Seeing the screen is a permission of its own, 'display-capture', whichever way a page asks. It is not on the list, so no page ever gets it.
  const used = ['media', 'notifications', 'clipboard-read', 'clipboard-sanitized-write', 'fullscreen', 'speaker-selection'];
  session.defaultSession.setPermissionRequestHandler((_w, what, answer, d) => answer(used.includes(what) && pos(d.requestingUrl)));
  session.defaultSession.setPermissionCheckHandler((_w, what, origin) => used.includes(what) && pos(origin));
  win.webContents.on('will-navigate', (e, url) => {
    const allowed = url.startsWith('file:') || (config.serverUrl && new URL(url).origin === new URL(config.serverUrl).origin);
    if (!allowed) { e.preventDefault(); outside(url); }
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
  h('claim', async () => { const r = await client.claim(); if (r === 'active') { await client.checkIn(); await client.refreshCatalogue(); computer.ask(); checkUpdate(); } return r; });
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
  // The This computer page, on the POS. Stop is allowed to any page of the POS: stopping is always safe.
  const fromComputerPage = e => { if (!fromPos(e) || !/^\/pos\/this-computer\/\d+$/.test(new URL(e.senderFrame.url).pathname)) throw new Error('Not allowed.'); };
  ipcMain.handle('computer:now', e => { fromComputerPage(e); return computerNow(); });
  ipcMain.handle('computer:stop', e => { if (!fromPos(e)) throw new Error('Not allowed.'); return stopEverything('Stop was pressed'); });
  ipcMain.handle('computer:which', e => { if (!fromPos(e)) throw new Error('Not allowed.'); return computerNow().id; });
  ipcMain.handle('computer:wake', e => { if (!fromPos(e)) throw new Error('Not allowed.'); watch(); return true; });
  ipcMain.handle('computer:check', e => { fromComputerPage(e); updater && updater.check(); return computerNow(); });
  ipcMain.handle('computer:install', e => { fromComputerPage(e); return installUpdate(true); });
  ipcMain.handle('device:printLabels', async e => {
    if (!fromPos(e) || !/^\/pos\/labels(\/print)?$/.test(new URL(e.senderFrame.url).pathname)) throw new Error('Not allowed.');
    const s = settings();
    if (!s.enabled || !s.labelPrinter) return 'no_printer';
    await new Promise((res, rej) => e.sender.print({ silent: true, deviceName: s.labelPrinter, printBackground: true, margins: { marginType: 'none' } },
      (ok, why) => (ok ? res() : rej(new Error(why || 'Printing failed')))));
    return 'printed';
  });

  if (config.lastVersion && config.lastVersion !== app.getVersion() && computer) computer.write('app', 'Updated from version ' + config.lastVersion + ' to ' + app.getVersion() + '.');
  if (config.lastVersion !== app.getVersion()) { config.lastVersion = app.getVersion(); saveConfig(); }
  for (const e of ['close', 'closed']) win.on(e, () => stopEverything('Stopped: the app was closed'));
  // Windows shutting down or signing out: never start an update then, it could be cut off half way.
  win.on('session-end', () => { windowsEnding = true; });
  win.on('query-session-end', () => { windowsEnding = true; });
  if (await offerUpdate()) return;
  await showOnlineOrOffline().catch(() => {}); // a click before the first page is open must never stop what follows
  watch(); setInterval(() => { if (computer) computer.check(); }, 1000); // time up and a silent POS are noticed here, even while a call hangs
  checkUpdate(); setInterval(checkUpdate, 6 * 3600 * 1000);
  setInterval(() => { if (client && client.state.token) syncAll(); }, 30000);
});
// First of all when the app is closing, however it is closed: nobody sees anything after the X is pressed.
app.on('before-quit', () => stopEverything('Stopped: the app was closed'));
app.on('window-all-closed', () => app.quit());
app.on('will-quit', e => {
  if (leaving) return;
  leaving = true; e.preventDefault();
  stopEverything('Stopped: the app was closed');
  // A new version waiting goes in quietly, ready for next time.
  const put = !windowsEnding && updater && updater.state === 'ready' ? updater.install(false).catch(() => false) : Promise.resolve();
  // The bar and the capture are already gone. The POS gets a moment to hear it; without the internet it ends the session itself.
  const told = Promise.race([help ? help.goodbye : null, new Promise(r => setTimeout(r, 1500))]);
  Promise.all([put, told]).finally(() => setImmediate(() => app.exit(0)));
});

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
