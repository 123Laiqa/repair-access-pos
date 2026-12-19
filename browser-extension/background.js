import { banner, hasSensitiveFields, run } from './page.js';

// State lives in chrome.storage.local: { server, token, session, log }. The token only works for one session.
const VIEW_KINDS = ['read_page'];
const CONTROL_KINDS = ['navigate', 'click', 'type', 'scroll', 'key', 'back'];
let looping = false;

const get = () => chrome.storage.local.get(['server', 'token', 'session', 'log']);
const set = (v) => chrome.storage.local.set(v);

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
  await set({ log: log.slice(0, 20) });
}

async function activeTab() {
  const [tab] = await chrome.tabs.query({ active: true, lastFocusedWindow: true });
  return tab;
}

async function showBanner(session) {
  const tab = await activeTab();
  if (!tab || !/^https?:/.test(tab.url || '')) return;
  const sharing = !!(session && session.can_view);
  const text = sharing ? `${session.helper} (${session.organisation}) can ${session.can_control ? 'see and control' : 'see'} this tab.` : '';
  chrome.scripting.executeScript({ target: { tabId: tab.id }, func: banner, args: [text, sharing] }).catch(() => {});
}

async function sendFrame(session) {
  const tab = await activeTab();
  if (!tab || !/^https?:/.test(tab.url || '')) return;
  const [check] = await chrome.scripting.executeScript({ target: { tabId: tab.id }, func: hasSensitiveFields }).catch(() => [{ result: true }]);
  if (check && check.result) return; // never send a picture of a page with password or card fields
  const image = await chrome.tabs.captureVisibleTab(tab.windowId, { format: 'jpeg', quality: 50 }).catch(() => null);
  if (image) await api('frame', { method: 'POST', body: { image } }).catch(() => {});
}

async function execute(cmd, session) {
  // Checked again here: the extension never acts beyond what the customer allowed, whatever the server sends.
  const allowed = (VIEW_KINDS.includes(cmd.kind) && session.can_view) || (CONTROL_KINDS.includes(cmd.kind) && session.can_control);
  let ok = false, result;
  try {
    if (!allowed) throw new Error('Not allowed by the customer.');
    const tab = await activeTab();
    if (!tab || !/^https?:/.test(tab.url || '')) throw new Error('This page cannot be used.');
    if (cmd.kind === 'navigate') { await chrome.tabs.update(tab.id, { url: cmd.payload.url }); result = 'Opened ' + cmd.payload.url; }
    else if (cmd.kind === 'back') { await chrome.tabs.goBack(tab.id); result = 'Went back'; }
    else {
      const [r] = await chrome.scripting.executeScript({ target: { tabId: tab.id }, func: run, args: [cmd] });
      const out = r ? r.result : '';
      if (out && typeof out === 'object' && out.error) throw new Error(out.error);
      result = out;
    }
    ok = true;
  } catch (e) { result = e.message; }
  await addLog(`${cmd.by_ai ? 'Repair Agent' : 'Helper'}: ${cmd.kind.replace('_', ' ')} — ${ok ? 'done' : result}`);
  await api('commands/' + cmd.id + '/result', { method: 'POST', body: { ok, result: String(result ?? '') } }).catch(() => {});
}

async function tick() {
  const { token } = await get();
  if (!token) return false;
  const data = await api('commands');
  await set({ session: data.session });
  if (data.session.status !== 'paired') { await finish(); return false; }
  chrome.action.setBadgeText({ text: data.session.can_control ? 'CTRL' : data.session.can_view ? 'VIEW' : '' });
  chrome.action.setBadgeBackgroundColor({ color: '#8a1f1f' });
  await showBanner(data.session);
  for (const cmd of data.commands || []) await execute(cmd, data.session);
  if (data.session.can_view) await sendFrame(data.session);
  return true;
}

async function loop() {
  if (looping) return;
  looping = true;
  try { while (await tick().catch(() => true)) await new Promise((r) => setTimeout(r, 2000)); } finally { looping = false; }
}

async function finish() {
  const { session } = await get();
  await set({ token: null, session: session ? { ...session, status: 'ended', can_view: false, can_control: false } : null });
  chrome.action.setBadgeText({ text: '' });
  await showBanner(null);
}

chrome.alarms.create('tick', { periodInMinutes: 0.5 });
chrome.alarms.onAlarm.addListener(() => loop());
chrome.runtime.onStartup.addListener(() => loop());
chrome.tabs.onActivated.addListener(async () => { const { session } = await get(); if (session && session.status === 'paired') showBanner(session); });

chrome.runtime.onMessage.addListener((msg, _sender, reply) => {
  (async () => {
    if (msg.type === 'pair') {
      const server = String(msg.server || '').replace(/\/+$/, '');
      if (!/^(https:\/\/[^\s/]+|http:\/\/(localhost|127\.0\.0\.1)(:\d+)?)$/i.test(server)) throw new Error('Enter the https:// address of your Repair Access POS.');
      await set({ server, token: null, log: [] });
      const data = await api('pair', { method: 'POST', body: { code: msg.code } });
      await set({ token: data.token, session: data.session });
      await addLog('Connected. Nothing is shared yet.');
      loop();
      return { session: data.session };
    }
    if (msg.type === 'consent' || msg.type === 'stop-sharing') {
      const view = msg.type === 'consent' && !!msg.view, control = view && msg.type === 'consent' && !!msg.control;
      const data = await api('consent', { method: 'POST', body: { view, control } });
      await set({ session: data.session });
      await addLog(control ? 'You allowed view and control.' : view ? 'You allowed view only.' : 'You stopped sharing.');
      await showBanner(data.session);
      chrome.action.setBadgeText({ text: control ? 'CTRL' : view ? 'VIEW' : '' });
      loop();
      return { session: data.session };
    }
    if (msg.type === 'end') {
      await api('end', { method: 'POST' }).catch(() => {});
      await finish();
      await addLog('You ended the session.');
      return {};
    }
    return get();
  })().then(reply, (e) => reply({ error: e.message }));
  return true;
});
