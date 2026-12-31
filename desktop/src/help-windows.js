'use strict';
// The two windows of screen help, and the capture. Both windows are files inside the app with their own narrow way in: a web page can't
// open them, read them or press their buttons.
const { BrowserWindow, desktopCapturer, ipcMain, screen } = require('electron');
const path = require('path');
const { hidden, within } = require('./private-pages');
const UI = path.join(__dirname, '..', 'ui');
const WIDE = 1280, WIDE_SCREEN = 1600, QUALITY = 60;

function local(file, options, info) {
  const w = new BrowserWindow(Object.assign({ show: false, minimizable: false, maximizable: false, fullscreenable: false, resizable: false, autoHideMenuBar: true, backgroundColor: '#ffffff',
    webPreferences: { preload: path.join(__dirname, '..', 'help-preload.js'), partition: 'ra-help', contextIsolation: true, sandbox: true, nodeIntegration: false, devTools: false } }, options));
  w.webContents.on('will-navigate', e => e.preventDefault()); w.webContents.setWindowOpenHandler(() => ({ action: 'deny' }));
  w.webContents.session.setPermissionRequestHandler((_w, _p, answer) => answer(false)); w.webContents.session.setPermissionCheckHandler(() => false);
  w.removeMenu && w.removeMenu();
  return w.loadFile(path.join(UI, file), { query: { info: JSON.stringify(info) } }).then(() => w);
}

/** The screens there are, by name and size only: nothing is captured to make this list. */
function screens() {
  const all = screen.getAllDisplays(), main = screen.getPrimaryDisplay().id;
  return all.map((d, i) => ({ id: String(d.id), name: all.length === 1 ? 'The whole screen' : 'The whole of screen ' + (i + 1) + (d.id === main ? ' (main)' : '') }));
}

class HelpWindows {
  /** @param {object} o  win(): the POS window; serverUrl(): the POS address; onBar(word): pause, resume or stop; onLost(): the bar has gone */
  constructor(o) {
    Object.assign(this, o); this.asked = null; this.bar_ = null;
    ipcMain.on('help:answer', (e, a) => {
      const q = this.asked; if (!q || q.w.isDestroyed() || e.sender !== q.w.webContents || e.senderFrame !== q.w.webContents.mainFrame) return;
      if (a && a.allow === true && !q.may) return; // the button is off for them; a message without it counts for nothing
      const what = a && a.what === 'window' ? 'window' : 'screen', known = screens().some(s => a && s.id === a.what);
      q.done(a && a.allow === true && (what === 'window' || known) ? { allow: true, what, screen: what === 'screen' ? a.what : null } : { allow: false });
    });
    ipcMain.on('help:bar', (e, word) => { if (this.bar_ && !this.bar_.isDestroyed() && e.sender === this.bar_.webContents && ['pause', 'resume', 'stop'].includes(word)) this.onBar(word); });
  }

  // ---- the box ----
  async ask(info) {
    const may = info.may, seconds = Math.max(5, Math.min(120, Number(info.seconds) || 120));
    if (this.win().isMinimized()) this.win().restore(); // the box belongs to that window and would be hidden with it
    const w = await local('help-ask.html', { width: 560, height: 560, useContentSize: true, title: 'Repair Access Till', parent: this.win(), modal: true, alwaysOnTop: true, closable: true }, { name: info.name, me: info.me, may, screens: screens() });
    return new Promise(done => {
      let over = false; const finish = a => { if (over) return; over = true; clearTimeout(t); this.asked = null; done(a); if (!w.isDestroyed()) w.destroy(); };
      const t = setTimeout(() => finish('gone'), seconds * 1000); // no answer: the POS ends the request at the same moment
      this.asked = { w, may, done: finish };
      w.on('closed', () => finish({ allow: false })); // closing the box is not a yes
      w.center(); w.show(); w.focus(); w.flashFrame(true);
    });
  }
  closeAsk() { if (this.asked) this.asked.done('gone'); }

  // ---- the red bar ----
  async show(name) {
    const at = screen.getDisplayMatching(this.win().getBounds()).workArea, width = Math.min(720, at.width);
    const w = this.bar_ = await local('help-bar.html', { width, height: 58, x: Math.round(at.x + (at.width - width) / 2), y: at.y + at.height - 58, frame: false, closable: false, movable: true, skipTaskbar: true, alwaysOnTop: true, hasShadow: true, backgroundColor: '#b42f27', title: 'Screen help' }, { name });
    w.setAlwaysOnTop(true, 'screen-saver'); w.setVisibleOnAllWorkspaces(true, { visibleOnFullScreen: true });
    const back = () => { if (this.bar_ === w && !w.isDestroyed()) { w.restore(); w.showInactive(); w.setAlwaysOnTop(true, 'screen-saver'); } };
    w.on('minimize', back); w.on('hide', back); w.on('always-on-top-changed', (_e, top) => { if (!top) back(); });
    w.on('moved', () => this.keepInside()); w.on('close', e => { if (this.bar_ === w) e.preventDefault(); });
    w.on('closed', () => { if (this.bar_ === w) { this.bar_ = null; this.onLost(); } }); w.webContents.on('render-process-gone', () => { if (this.bar_ === w) this.onLost(); });
    w.showInactive();
  }
  /** Dragged off the edge it would be as good as hidden. */
  keepInside() {
    const w = this.bar_; if (!w || w.isDestroyed()) return;
    const b = w.getBounds(), a = screen.getDisplayMatching(b).workArea, x = Math.max(a.x, Math.min(b.x, a.x + a.width - b.width)), y = Math.max(a.y, Math.min(b.y, a.y + a.height - b.height));
    if (x !== b.x || y !== b.y) w.setPosition(x, y);
  }
  ok() { const w = this.bar_; return !!w && !w.isDestroyed() && w.isVisible() && !w.isMinimized() && !w.webContents.isCrashed(); }
  update(s) { const w = this.bar_; if (!w || w.isDestroyed()) return; this.keepInside(); w.moveTop(); w.webContents.send('help:now', s); }
  hide() { const w = this.bar_; this.bar_ = null; if (w && !w.isDestroyed()) w.destroy(); }

  // ---- the capture: from here only, and only what was chosen ----
  async capture(live) {
    const win = this.win();
    if (win.isDestroyed()) throw new Error('gone');
    const c = win.webContents, showing = win.isVisible() && !win.isMinimized();
    if (live.what === 'window' && !showing) return { note: 'none' };
    // Looked at before and after the picture is taken: a sign-in page that opened in between is not sent either.
    let moved = false; const on = () => { moved = true; }; c.on('did-start-navigation', on);
    try {
      if (showing && await hidden(c, this.serverUrl())) return { note: 'private' };
      let image;
      try { image = live.what === 'window' ? await within(c.capturePage(), 4000) : await this.wholeScreen(live.screen); }
      catch (e) { if (e.message === 'gone') throw e; return { note: 'none' }; }
      if (moved || (win.isVisible() && !win.isMinimized() && await hidden(c, this.serverUrl()))) return { note: 'private' };
      if (image.isEmpty()) return { note: 'none' };
      const wide = live.what === 'window' ? WIDE : WIDE_SCREEN;
      if (image.getSize().width > wide) image = image.resize({ width: wide, quality: 'good' });
      return { picture: image.toJPEG(QUALITY) };
    } finally { if (!c.isDestroyed()) c.removeListener('did-start-navigation', on); }
  }
  async wholeScreen(id) {
    const all = screen.getAllDisplays(), d = all.find(x => String(x.id) === id); if (!d) throw new Error('gone');
    const wide = Math.min(WIDE_SCREEN, Math.round(d.size.width * d.scaleFactor));
    const found = await within(desktopCapturer.getSources({ types: ['screen'], thumbnailSize: { width: wide, height: Math.round(wide * d.size.height / d.size.width) } }), 6000);
    const s = found.find(x => x.display_id === id) || (all.length === 1 && found.length === 1 ? found[0] : null); // never a guess between two screens
    if (!s) throw new Error('gone');
    return s.thumbnail;
  }
}
module.exports = { HelpWindows, screens };
