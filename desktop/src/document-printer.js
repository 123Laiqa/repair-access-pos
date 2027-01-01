'use strict';

// Electron 45 falls back to A4 even with usePrinterDefaultPageSize if
// lookup fails. Only accept an explicit, matching CUPS media selection
// and ready size. Never infer width or page length from a queue name.
function pageFor(printer, format, platform) {
  const o = printer.options || {};
  // Electron 45 exposes platform options, no top-level status.
  const state = o['printer-state'];
  const accepting = o['printer-is-accepting-jobs'];
  const reasons = o['printer-state-reasons'];
  if ((state !== undefined && state !== '3') ||
      (accepting !== undefined && accepting !== 'true') ||
      (reasons !== undefined && reasons !== 'none')) return null;
  if (format === 'a4') return 'A4';
  if (!['darwin', 'linux'].includes(platform) ||
      state !== '3' || accepting !== 'true' || reasons !== 'none') return null;

  const selected = o.media ?? o['media-default'];
  if (typeof selected !== 'string' || selected !== o['media-ready'] ||
      ['media-default', 'PageSize', 'PageRegion'].some(k => k in o && o[k] !== selected)) return null;
  const size = /^(?:custom_[a-z0-9.-]+_|roll_)?80x([1-9]\d{2,3})mm$/i.exec(selected);
  if (!size) return null;
  return { width: 80000, height: Number(size[1]) * 1000 };
}

// Only the main process sees OS queue names. The renderer requests a format,
// never a device, URL, file, job body or tenant.
function registerDocumentPrinter({ ipcMain, win, dialog, pairing, read, save, BrowserWindow, platform = process.platform }) {
  const wc = win.webContents;
  let busy = false;
  async function route(event, format) {
    const frame = event.senderFrame;
    const initial = pairing();
    if (!initial || !frame || frame !== wc.mainFrame || event.sender !== wc) return 'unavailable';
    const url = new URL(frame.url);
    const sale = /^\/pos\/sales\/[1-9]\d*$/.test(url.pathname);
    const report = /^\/pos\/financial\/cash\/[1-9]\d*\/report$/.test(url.pathname);
    if (url.origin !== initial.origin || !(sale || report) ||
        !(format === 'a4' || (sale && format === '80'))) return 'unavailable';

    const { shop_id, branch_id, device_id } = initial;
    if (![shop_id, branch_id, device_id].every(n => Number.isSafeInteger(n) && n > 0)) return 'unavailable';
    const key = JSON.stringify([url.origin, shop_id, branch_id, device_id]);
    const current = () => {
      const p = pairing();
      return p && p.origin === initial.origin && p.shop_id === shop_id && p.branch_id === branch_id &&
        p.device_id === device_id && wc.mainFrame === frame && frame.url === url.href && !wc.isLoadingMainFrame();
    };
    async function authorize() {
      if (!current()) throw Error();
      const response = await wc.session.fetch(url.origin + url.pathname, {
        redirect: 'error', credentials: 'include', cache: 'no-store', signal: AbortSignal.timeout(8000),
        headers: { Accept: 'application/json', 'X-Till-Printer': String(device_id) }
      });
      if (!response.ok) throw Error();
      const scope = await response.json();
      if (!current() || scope.shop !== shop_id || scope.branch !== branch_id || scope.device !== device_id ||
          !Number.isSafeInteger(scope.user) || typeof scope.manage !== 'boolean') throw Error();
      return scope;
    }
    const actor = await authorize();
    async function queues() {
      const printers = await wc.getPrintersAsync();
      const ready = new Map();
      for (const printer of printers) {
        const name = printer.name;
        if (typeof name !== 'string' || !name.trim() || name.includes('\0') ||
            printers.filter(p => p.name === name).length !== 1) continue;
        const page = pageFor(printer, format, platform);
        if (page) ready.set(name, page);
      }
      return ready;
    }
    const title = format === '80' ? '80 mm receipt' : report ? 'A4 till report' : 'A4 invoice';
    async function ask(message, detail, actions) {
      if (!current()) throw Error();
      const buttons = ['Cancel', ...actions];
      const { response } = await dialog.showMessageBox(win, { title, message, detail, buttons,
        defaultId: 0, cancelId: 0, noLink: true });
      return buttons[response];
    }
    const routes = read(key) || {};
    let name = routes[format];
    const other = routes[format === '80' ? 'a4' : '80'];
    const ready = await queues();
    const list = [...ready.keys()].filter(n => n !== other);
    const available = list.includes(name);
    const actions = available ? ['Print'] : [];
    if (actor.manage) actions.push('Choose printer');
    if (actor.manage && name) actions.push('Clear assignment');
    if (!actions.length) return 'unavailable';
    const action = await ask(title + ' #' + url.pathname.match(/\d+/)[0],
      available ? 'Print the document on screen to ' + name + '?' : 'No separate printer available for this format.', actions);
    if (action === 'Clear assignment') {
      const fresh = await authorize();
      if (!fresh.manage || fresh.user !== actor.user || !current()) return 'unavailable';
      save(key, { ...routes, [format]: null });
      return 'cleared';
    }
    let operation = action;
    if (action === 'Choose printer') {
      if (!list.length) return 'unavailable';
      let i = 0;
      do {
        name = list[i];
        operation = await ask('Printer ' + (i + 1) + ' of ' + list.length, name,
          ['Save', 'Test page', ...(list.length > 1 ? ['Next'] : [])]);
        i = (i + 1) % list.length;
      } while (operation === 'Next');
    }
    if (!['Print', 'Save', 'Test page'].includes(operation)) return 'cancelled';
    // For test pages the hidden window must finish loading before the
    // final authorization and media check. Both paths submit at most once.
    async function submit(target) {
      const fresh = await authorize();
      if (fresh.user !== actor.user || (operation !== 'Print' && !fresh.manage)) return 'unavailable';
      const pageSize = (await queues()).get(name);
      if (!pageSize || JSON.stringify(pageSize) !== JSON.stringify(ready.get(name)) || !current()) return 'unavailable';
      if (operation === 'Save') {
        save(key, { ...routes, [format]: name });
        return 'saved';
      }
      const options = { silent: true, deviceName: name, printBackground: true, pageSize };
      await new Promise((resolve, reject) => target.print(options, ok => ok ? resolve() : reject(Error())));
      return 'sent';
    }
    if (operation !== 'Test page') return submit(wc);
    const w = new BrowserWindow({ show: false, webPreferences: {
      contextIsolation: true, sandbox: true, nodeIntegration: false, javascript: false
    } });
    try {
      const html = '<pre>Repair Access\nTest only — ' + title + '</pre>';
      await w.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
      return await submit(w.webContents);
    } finally {
      if (!w.isDestroyed()) w.close();
    }
  }
  ipcMain.handle('device:document', async (event, format) => {
    if (busy) return 'busy';
    busy = true;
    try { return await route(event, format); }
    catch { return 'failed'; }
    finally { busy = false; }
  });
}

module.exports = { registerDocumentPrinter };
