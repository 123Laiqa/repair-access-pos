import { page } from './page.js';

// chrome.storage.local: { server, token, session, log, sharedTab, askEach, ask, paused }. The token works for one session only.
// Only the one tab the customer chose is ever shown or controlled. Whole-screen sharing is separate and for looking only.
const VIEW_KINDS = ['read_page', 'collect_table', 'collect_screen'];
const CONTROL_KINDS = ['navigate', 'click', 'type', 'scroll', 'key', 'back'];
const NO_ASK = ['read_page', 'collect_screen', 'scroll'];
const ALWAYS_ASK = /delete|remove|erase|clear|reset|cancel|close account|pay|buy|purchase|order now|checkout|charge|refund|transfer|send|email|text|publish|subscribe|upgrade|confirm|save|import|sign ?out|log ?out/i;
const ASK_SECONDS = 60;
let looping = false;
let choices = 0; // goes up with every choice the customer makes, so an older answer from the server can't undo it

const get = () => chrome.storage.local.get(['server', 'token', 'session', 'log', 'sharedTab', 'askEach', 'ask', 'paused']);
const set = (v) => chrome.storage.local.set(v);
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const isWeb = (tab) => !!tab && /^https?:/.test(tab.url || '');

async function api(path, { method = 'GET', body } = {}) {
  const { server, token } = await get();
  const res = await fetch(server + '/api/v1/browser-assist/' + path, {
    method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: 'Bearer ' + token } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  if (res.status === 401 || res.status === 410) { await finish(); throw new Error('The session has ended.'); }
  if (res.status === 204) return null;
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.message || 'Request failed (' + res.status + ').');
  return data;
}

async function addLog(line) {
  const { log = [] } = await get();
  log.unshift({ at: new Date().toLocaleTimeString(), line });
  await set({ log: log.slice(0, 30) });
}

async function inPage(tabId, op, arg, allFrames = false) {
  const out = await chrome.scripting.executeScript({ target: { tabId, allFrames }, func: page, args: [op, arg ?? null] });
  return allFrames ? out.map((r) => r.result) : out[0] && out[0].result;
}

/** True unless we are sure no password, card or code box is showing. */
async function showsPrivate(tab) {
  if (/^(chrome:\/\/newtab|chrome-extension:\/\/)/.test(tab.url || '')) return false;
  try { return (await inPage(tab.id, 'private', null, true)).some((r) => r !== false); } catch (e) { return true; }
}

async function sharedTab() {
  const { sharedTab: id } = await get();
  return id ? chrome.tabs.get(id).catch(() => null) : null;
}

async function currentWebTab() {
  const [tab] = await chrome.tabs.query({ active: true, lastFocusedWindow: true });
  if (!isWeb(tab)) throw new Error('Open the website you want to share first, then try again.');
  return tab;
}

function badge(s) {
  chrome.action.setBadgeText({ text: s && s.can_control ? 'CTRL' : s && s.can_screen ? 'SCRN' : s && s.can_view ? 'VIEW' : '' });
  chrome.action.setBadgeBackgroundColor({ color: '#8a1f1f' });
}

async function showBanner() {
  const { session: s, ask, sharedTab: id } = await get();
  badge(s);
  if (!id) return;
  const sharing = !!(s && s.status === 'paired' && s.can_view);
  const text = sharing ? `${s.helper} (${s.organisation}) can ${s.can_control ? 'see and control' : 'see'} this tab${s.can_screen ? ' and see your whole screen' : ''}.` : '';
  await inPage(id, 'banner', { text, sharing, ask: ask && ask.answer === undefined ? { id: ask.id, text: ask.text } : null }).catch(() => {});
}

const sendNote = (source, note) => api('frame', { method: 'POST', body: { source, note } }).catch(() => {});

async function sendFrame() {
  const tab = await sharedTab();
  if (!tab) return consent(false, false, false, 'The shared tab was closed, so sharing stopped.');
  if (!isWeb(tab)) return sendNote('tab', 'not_web');
  if (!tab.active) return sendNote('tab', 'other_tab');
  if (await showsPrivate(tab)) return sendNote('tab', 'private');
  const image = await chrome.tabs.captureVisibleTab(tab.windowId, { format: 'jpeg', quality: 50 }).catch(() => null);
  // The picture is of whatever tab is showing, so check again before it leaves the computer.
  const after = await sharedTab();
  if (!after || !after.active || after.url !== tab.url) return;
  if (await showsPrivate(after)) return sendNote('tab', 'private');
  const { session } = await get();
  if (image && session && session.can_view) await api('frame', { method: 'POST', body: { source: 'tab', image } }).catch(() => {});
}

/** Whole screen: hidden while any Chrome window (or any tab at all, when a tab was picked) shows a password, card or code box, or while paused. */
async function screenNote(surface) {
  const { session: s, paused } = await get();
  if (!s || s.status !== 'paired' || !s.can_screen) return 'stopped';
  if (paused) return 'paused';
  for (const w of await chrome.windows.getAll({ populate: true })) {
    const tabs = surface === 'browser' ? (w.tabs || []).filter((t) => !t.discarded) : w.state === 'minimized' ? [] : (w.tabs || []).filter((t) => t.active);
    for (const tab of tabs) if (await showsPrivate(tab)) return 'private';
  }
  return null;
}

/** Asks on the page and in the pop-up. Anything but a real click on Allow means no. */
async function askCustomer(cmd, text) {
  await set({ ask: { id: cmd.id, text: `${cmd.by_ai ? 'The AI helper' : 'Your helper'} wants to: ${text}. Allow it?` } });
  chrome.action.setBadgeText({ text: 'ASK' });
  let ok = false;
  for (let i = 0; i < ASK_SECONDS * 2; i++) {
    if (i % 4 === 0) await showBanner();
    const { ask, session } = await get();
    if (!session || !(VIEW_KINDS.includes(cmd.kind) ? session.can_view : session.can_control) || !ask || ask.id !== cmd.id) break;
    if (ask.answer !== undefined) { ok = ask.answer === true; break; }
    await wait(500);
  }
  await set({ ask: null });
  await showBanner();
  return ok;
}

async function execute(cmd) {
  let ok = false, result, text = cmd.kind.replace('_', ' ');
  // Checked again here and just before acting: the extension never does more than the customer allowed, whatever the server sends.
  const allowed = async () => {
    const { session: s } = await get();
    return !!s && s.status === 'paired' && ((VIEW_KINDS.includes(cmd.kind) && s.can_view) || (CONTROL_KINDS.includes(cmd.kind) && s.can_control));
  };
  const describe = async (tab) => {
    if (cmd.kind === 'navigate') return { text: 'Open ' + cmd.payload.url, label: '' };
    if (cmd.kind === 'back') return { text: 'Go back a page', label: '' };
    const d = await inPage(tab.id, 'describe', cmd);
    if (d && d.error) throw new Error(d.error);
    return d || { text, label: '' };
  };
  try {
    if (!await allowed()) throw new Error('Not allowed by the customer.');
    let tab = await sharedTab();
    if (!isWeb(tab)) throw new Error('This page cannot be used.');
    if (cmd.by_ai && (await get()).session.moving && cmd.kind === 'navigate' && new URL(cmd.payload.url).origin !== new URL(tab.url).origin) throw new Error('The AI helper can only use the website you are sharing.');
    if (!NO_ASK.includes(cmd.kind)) {
      const { askEach } = await get();
      const what = await describe(tab);
      text = what.text;
      if (askEach !== false || ALWAYS_ASK.test(what.label) || (cmd.kind === 'key' && cmd.payload.key === 'Enter')) {
        const url = tab.url;
        if (!await askCustomer(cmd, text)) throw new Error('The customer said no, or did not answer.');
        const now = choices, fresh = await api('state'); // the session may have been ended elsewhere meanwhile
        if (choices === now) await set({ session: fresh.session });
        tab = await sharedTab();
        if (!await allowed()) throw new Error('Not allowed by the customer.');
        if (!isWeb(tab) || tab.url !== url || (await describe(tab)).text !== text) throw new Error('The page changed, so nothing was done. Try again.');
      }
    }
    if (cmd.kind === 'navigate') { await chrome.tabs.update(tab.id, { url: cmd.payload.url }); result = 'Opened ' + cmd.payload.url; }
    else if (cmd.kind === 'back') { await chrome.tabs.goBack(tab.id); result = 'Went back'; }
    else {
      const out = await inPage(tab.id, 'run', cmd);
      if (out && typeof out === 'object' && out.error) throw new Error(out.error);
      result = out;
    }
    ok = true;
  } catch (e) { result = e.message; }
  await addLog(`${cmd.by_ai ? 'AI helper' : 'Helper'}: ${text} — ${ok ? 'done' : result}`);
  await api('commands/' + cmd.id + '/result', { method: 'POST', body: { ok, result: String(result ?? '') } }).catch(() => {});
}

async function consent(view, control, screen, line) {
  choices++;
  const { session: was } = await get();
  // Stopping takes effect here first, even if the internet is down.
  if (was) await set({ session: { ...was, can_view: view && was.can_view, can_control: control && was.can_control, can_screen: screen && was.can_screen }, ...(control ? {} : { ask: null }) });
  await showBanner();
  const data = await api('consent', { method: 'POST', body: { view, control, screen } });
  await set({ session: data.session, ...(view ? {} : { sharedTab: null }) });
  await addLog(line || (screen ? 'You shared your whole screen, to look at only.' : control ? 'You allowed seeing and control.' : view ? 'You allowed seeing only.' : 'You stopped sharing.'));
  await showBanner();
  return { session: data.session };
}

async function tick() {
  const { token } = await get();
  if (!token) return false;
  const before = choices, data = await api('commands');
  if (choices !== before) return true; // anything handed over meanwhile is left undone
  await set({ session: data.session });
  if (data.session.status !== 'paired') { await finish(); return false; }
  await showBanner();
  if (data.session.can_view) await sendFrame();
  for (const cmd of data.commands || []) await execute(cmd);
  return true;
}

async function loop() {
  if (looping) return;
  looping = true;
  try { while (await tick().catch(() => true)) await wait(2000); } finally { looping = false; }
}

async function finish() {
  choices++;
  const { session } = await get();
  await set({ token: null, ask: null, paused: false, session: session ? { ...session, status: 'ended', can_view: false, can_control: false, can_screen: false } : null });
  await showBanner();
  await set({ sharedTab: null });
}

chrome.alarms.create('tick', { periodInMinutes: 0.5 });
chrome.alarms.onAlarm.addListener(() => loop());
chrome.runtime.onStartup.addListener(() => loop());
chrome.tabs.onRemoved.addListener(async (id) => {
  const { sharedTab: shared, token } = await get();
  if (token && shared === id) consent(false, false, false, 'The shared tab was closed, so sharing stopped.').catch(() => {});
});
// Closing the screen-sharing window, or pressing Chrome's own "Stop sharing", takes the whole screen back.
chrome.runtime.onConnect.addListener((port) => {
  if (port.name === 'screen') port.onDisconnect.addListener(async () => {
    const { session: s, token } = await get();
    if (token && s && s.can_screen) consent(s.can_view, s.can_control, false, 'You stopped sharing your whole screen.').catch(() => {});
  });
});

async function handle(msg, sender) {
  const { session: s } = await get();
  if (sender.tab && !String(sender.url || '').startsWith(chrome.runtime.getURL('')) && !['stop-sharing', 'answer'].includes(msg.type)) throw new Error('Not allowed.');
  switch (msg.type) {
    case 'pair': {
      const server = String(msg.server || '').replace(/\/+$/, '');
      if (!/^(https:\/\/[^\s/]+|http:\/\/(localhost|127\.0\.0\.1)(:\d+)?)$/i.test(server)) throw new Error('Enter the https:// address of your Repair Access POS.');
      await set({ server, token: null, log: [], sharedTab: null, ask: null, askEach: true, paused: false });
      const data = await api('pair', { method: 'POST', body: { code: msg.code } });
      await set({ token: data.token, session: data.session });
      await addLog('Connected. Nothing is shared yet.');
      loop();
      return { session: data.session };
    }
    case 'consent': {
      if (!s) throw new Error('Connect first.');
      if (msg.view && !s.can_view) await set({ sharedTab: (await currentWebTab()).id });
      const out = await consent(!!msg.view, !!msg.view && !!msg.control, !!msg.view && s.can_screen);
      loop();
      return out;
    }
    case 'share-this-tab': {
      const tab = await currentWebTab(), old = (await get()).sharedTab;
      if (old && old !== tab.id) await inPage(old, 'banner', { sharing: false }).catch(() => {});
      await set({ sharedTab: tab.id, ask: null });
      await addLog('You chose another tab to share.');
      await showBanner();
      return {};
    }
    case 'ask-each':
      await set({ askEach: !!msg.on });
      await addLog(msg.on ? 'You asked to allow each step.' : 'You allowed ordinary steps without asking. Saving, paying, sending and deleting still ask.');
      return {};
    case 'answer': {
      const { ask } = await get();
      if (ask && ask.id === msg.id && ask.answer === undefined) await set({ ask: { ...ask, answer: msg.ok === true } });
      return {};
    }
    case 'stop-sharing': return consent(false, false, false);
    case 'open-screen': await chrome.windows.create({ url: 'share.html', type: 'popup', width: 460, height: 560 }); return {};
    case 'screen-start':
      if (!s || !s.can_view) throw new Error('Allow them to see a tab first.');
      await set({ paused: false });
      return consent(true, s.can_control, true);
    case 'screen-pause': await set({ paused: !!msg.on }); if (msg.on) await sendNote('screen', 'paused'); return {};
    case 'screen-check': return { note: await screenNote(msg.surface) };
    case 'screen-frame': {
      const note = await screenNote(msg.surface);
      if (note === null) await api('frame', { method: 'POST', body: { source: 'screen', image: msg.image } });
      else if (note !== 'stopped') await sendNote('screen', note);
      return { note };
    }
    case 'end':
      await api('end', { method: 'POST' }).catch(() => {});
      await finish();
      await addLog('You ended the session.');
      return {};
    default: {
      const st = await get(), tab = await sharedTab();
      return { ...st, token: !!st.token, tabTitle: tab ? tab.title : null };
    }
  }
}
chrome.runtime.onMessage.addListener((msg, sender, reply) => {
  handle(msg, sender).then(reply, (e) => reply({ error: e.message }));
  return true;
});
