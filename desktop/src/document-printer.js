'use strict';

// Only the main process sees OS queue names. The renderer requests a format,
// never a device, URL, file, job body or tenant.
function registerDocumentPrinter({ ipcMain, win, dialog, pairing, read, save, testPage }) {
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
    const queues = async () => (await wc.getPrintersAsync()).map(p => p.name).filter(n => typeof n === 'string' && n.trim());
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
    const list = (await queues()).filter(n => n !== other);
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
    const fresh = await authorize();
    if (fresh.user !== actor.user || (operation !== 'Print' && !fresh.manage) ||
        !(await queues()).includes(name) || !current()) return 'unavailable';
    if (operation === 'Save') {
      save(key, { ...routes, [format]: name });
      return 'saved';
    }
    const options = { silent: true, deviceName: name, printBackground: true };
    if (format === 'a4') options.pageSize = 'A4';
    if (operation === 'Test page') await testPage(options, title);
    else await new Promise((resolve, reject) => wc.print(options, ok => ok ? resolve() : reject(Error())));
    return 'sent';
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
